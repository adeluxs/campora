<?php

namespace App\Jobs;

use App\Models\Video;
use App\Services\Video\LocalVideoProvider;
use App\Services\Video\ProviderEvent;
use App\Services\Video\VideoProviderManager;
use App\Services\Video\VideoService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/**
 * Converts an uploaded video into adaptive HLS (360p for weak data, 720p) plus a thumbnail, on our own server.
 * Runs on the "video" queue with a single, low-priority worker so conversions never starve the API of CPU.
 */
class TranscodeVideo implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 900;

    public function __construct(public string $videoId) {}

    public function handle(VideoService $videos, VideoProviderManager $providers): void
    {
        $cfg = config('video.providers.local');
        /** @var LocalVideoProvider $provider */
        $provider = $providers->driver('local');
        $video = Video::find($this->videoId);
        $source = $provider->incomingPath($this->videoId);
        if (! $video || ! is_file($source)) {
            return;
        }

        $probe = $this->probe($cfg['ffprobe'], $source);
        $stream = collect($probe['streams'] ?? [])->firstWhere('codec_type', 'video');
        if (! $stream) {
            $this->fail($videos, $video, $source, 'That file is not a video we can play.');

            return;
        }
        $duration = (float) ($probe['format']['duration'] ?? $stream['duration'] ?? 0);
        $limits = config('campora.video');
        if ($duration < $limits['min_duration_seconds'] - 0.5 || $duration > $limits['max_duration_seconds'] + 0.5) {
            $this->fail($videos, $video, $source, 'Videos must be between '.$limits['min_duration_seconds'].' seconds and '
                .intdiv($limits['max_duration_seconds'], 60).' minutes.');

            return;
        }
        [$width, $height] = $this->displaySize($stream);
        $hasAudio = collect($probe['streams'] ?? [])->contains('codec_type', 'audio');

        $disk = Storage::disk($cfg['media_disk']);
        $dir = $cfg['media_dir'].'/'.$this->videoId;
        $disk->deleteDirectory($dir);
        $disk->makeDirectory($dir);
        $out = $disk->path($dir);

        $this->run($this->hlsCommand($cfg, $source, $out, $hasAudio), $cfg['transcode_timeout']);
        $this->run([$cfg['ffmpeg'], '-y', '-v', 'error', '-ss', (string) min(1, $duration / 2), '-i', $source,
            '-frames:v', '1', '-vf', 'scale=540:-2', '-q:v', '4', $out.'/thumb.jpg'], 120);

        @unlink($source);
        $videos->applyEvent($video, new ProviderEvent(
            eventId: 'local:'.$this->videoId,
            type: ProviderEvent::READY,
            assetId: 'local_'.$this->videoId,
            playbackUrl: $provider->mediaUrl($this->videoId, 'master.m3u8'),
            thumbnailUrl: $provider->mediaUrl($this->videoId, 'thumb.jpg'),
            durationSeconds: round($duration, 2),
            width: $width,
            height: $height,
            videoId: $this->videoId,
        ));
    }

    public function failed(?\Throwable $e): void
    {
        $video = Video::find($this->videoId);
        if ($video) {
            app(VideoService::class)->applyEvent($video, new ProviderEvent('local-failed:'.$this->videoId, ProviderEvent::FAILED,
                'local_'.$this->videoId, failureReason: 'We could not process this video. Try exporting it as MP4 and upload again.'));
        }
    }

    /** One ffmpeg pass producing all renditions, aligned 4-second segments and a master playlist. */
    private function hlsCommand(array $cfg, string $source, string $out, bool $hasAudio): array
    {
        $r = $cfg['renditions'];
        $n = count($r);
        $split = "[0:v]split={$n}".implode('', array_map(fn ($i) => "[v{$i}]", array_keys($r)));
        $scales = array_map(fn ($i, $x) => "[v{$i}]scale=w='if(gt(iw,ih),-2,min({$x['short_side']},iw))':h='if(gt(iw,ih),min({$x['short_side']},ih),-2)'[v{$i}o]",
            array_keys($r), $r);

        $cmd = [$cfg['ffmpeg'], '-y', '-v', 'error', '-i', $source, '-filter_complex', $split.';'.implode(';', $scales)];
        foreach ($r as $i => $x) {
            array_push($cmd, '-map', "[v{$i}o]", "-c:v:{$i}", 'libx264', "-b:v:{$i}", $x['bitrate'], "-maxrate:v:{$i}", $x['maxrate'],
                "-bufsize:v:{$i}", $x['maxrate']);
        }
        if ($hasAudio) {
            foreach ($r as $i => $x) {
                array_push($cmd, '-map', 'a:0');
            }
            array_push($cmd, '-c:a', 'aac', '-b:a', '96k', '-ac', '2');
        }
        $map = implode(' ', array_map(fn ($i) => $hasAudio ? "v:{$i},a:{$i},name:{$r[$i]['name']}" : "v:{$i},name:{$r[$i]['name']}", array_keys($r)));
        array_push($cmd,
            '-preset', 'veryfast', '-profile:v', 'main', '-pix_fmt', 'yuv420p',
            '-force_key_frames', 'expr:gte(t,n_forced*4)', '-sc_threshold', '0',
            '-f', 'hls', '-hls_time', '4', '-hls_playlist_type', 'vod', '-hls_flags', 'independent_segments',
            '-hls_segment_filename', $out.'/%v/seg_%03d.ts', '-master_pl_name', 'master.m3u8',
            '-var_stream_map', $map, $out.'/%v/index.m3u8');

        return $cmd;
    }

    private function probe(string $ffprobe, string $source): array
    {
        $p = new Process([$ffprobe, '-v', 'error', '-print_format', 'json', '-show_format', '-show_streams', $source]);
        $p->setTimeout(60)->run();

        return json_decode($p->getOutput(), true) ?: [];
    }

    /** Width/height as displayed, accounting for phone rotation metadata. */
    private function displaySize(array $stream): array
    {
        $w = (int) ($stream['width'] ?? 0);
        $h = (int) ($stream['height'] ?? 0);
        $side = collect($stream['side_data_list'] ?? [])->first(fn ($d) => isset($d['rotation']));
        $rotation = (int) ($stream['tags']['rotate'] ?? $side['rotation'] ?? 0);

        return abs($rotation) % 180 === 90 ? [$h, $w] : [$w, $h];
    }

    private function run(array $cmd, int $timeout): void
    {
        $p = new Process($cmd);
        $p->setTimeout($timeout)->mustRun();
    }

    private function fail(VideoService $videos, Video $video, string $source, string $reason): void
    {
        @unlink($source);
        $videos->applyEvent($video, new ProviderEvent('local-failed:'.$this->videoId, ProviderEvent::FAILED, 'local_'.$this->videoId,
            failureReason: $reason));
    }
}
