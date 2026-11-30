import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import 'package:share_plus/share_plus.dart';
import 'package:video_player/video_player.dart';
import 'package:cached_network_image/cached_network_image.dart';

import '../api/models.dart';
import '../state/session.dart';
import '../theme.dart';
import '../widgets/common.dart';

class FeedScreen extends StatefulWidget {
  const FeedScreen({super.key});
  @override
  State<FeedScreen> createState() => _FeedScreenState();
}

class _FeedScreenState extends State<FeedScreen> {
  bool following = false;
  int _key = 0;

  @override
  Widget build(BuildContext context) {
    final session = context.watch<Session>();
    return Scaffold(
      backgroundColor: Colors.black,
      body: Stack(children: [
        VerticalFeed(key: ValueKey('${following ? 'following' : 'fyp'}-$_key'), source: following ? '/feed/following' : '/feed/for-you'),
        SafeArea(
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: 6),
            child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
              _Tab('Following', following, () {
                if (!session.signedIn) {
                  context.push('/login?next=/');
                  return;
                }
                setState(() => following = true);
              }),
              const SizedBox(width: 18),
              _Tab('For You', !following, () => setState(() {
                    if (!following) _key++; // tap again to refresh
                    following = false;
                  })),
            ]),
          ),
        ),
        if (session.signedIn)
          SafeArea(
            child: Align(
              alignment: Alignment.topRight,
              child: IconButton(icon: const Icon(Icons.notifications_none), onPressed: () => context.push('/notifications'), tooltip: 'Notifications'),
            ),
          ),
      ]),
    );
  }
}

class _Tab extends StatelessWidget {
  const _Tab(this.label, this.active, this.onTap);
  final String label;
  final bool active;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) => InkWell(
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.only(bottom: 4),
          decoration: BoxDecoration(border: Border(bottom: BorderSide(color: active ? Colors.white : Colors.transparent, width: 2))),
          child: Text(label, style: TextStyle(fontWeight: FontWeight.w800, color: active ? Colors.white : Colors.white60, shadows: const [Shadow(blurRadius: 6)])),
        ),
      );
}

/// Full-screen vertical pager over a cursor-paginated feed endpoint.
class VerticalFeed extends StatefulWidget {
  const VerticalFeed({super.key, required this.source, this.initial});
  final String source;
  final List<Video>? initial;
  @override
  State<VerticalFeed> createState() => _VerticalFeedState();
}

class _VerticalFeedState extends State<VerticalFeed> {
  final _videos = <Video>[];
  String? _cursor;
  bool _loading = false;
  bool _done = false;
  Object? _error;
  int _current = 0;

  @override
  void initState() {
    super.initState();
    if (widget.initial != null) {
      _videos.addAll(widget.initial!);
      _done = true;
    } else {
      _load();
    }
  }

  Future<void> _load() async {
    if (_loading || _done) return;
    setState(() => _loading = true);
    try {
      final page = await context.read<Session>().api.videos(widget.source, cursor: _cursor);
      if (!mounted) return;
      setState(() {
        _videos.addAll(page.items.where((v) => !_videos.any((o) => o.id == v.id)));
        _cursor = page.nextCursor;
        _done = page.nextCursor == null;
        _error = null;
      });
    } catch (e) {
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_videos.isEmpty) {
      if (_error != null) return ErrorRetry(error: _error!, onRetry: _load);
      if (_loading) return const Center(child: CircularProgressIndicator());
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(32),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            const Text('Nothing here yet', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
            const SizedBox(height: 8),
            const Text('Follow creators or explore campuses to fill your feed.', textAlign: TextAlign.center, style: TextStyle(color: Brand.muted)),
            const SizedBox(height: 16),
            OutlinedButton(onPressed: () => context.go('/discover'), child: const Text('Discover creators')),
          ]),
        ),
      );
    }
    return RefreshIndicator(
      onRefresh: () async {
        setState(() {
          _videos.clear();
          _cursor = null;
          _done = false;
        });
        await _load();
      },
      child: PageView.builder(
        scrollDirection: Axis.vertical,
        itemCount: _videos.length,
        onPageChanged: (i) {
          setState(() => _current = i);
          if (i >= _videos.length - 3) _load();
        },
        itemBuilder: (context, i) => VideoSlide(video: _videos[i], active: i == _current),
      ),
    );
  }
}

class VideoSlide extends StatefulWidget {
  const VideoSlide({super.key, required this.video, required this.active});
  final Video video;
  final bool active;
  @override
  State<VideoSlide> createState() => _VideoSlideState();
}

class _VideoSlideState extends State<VideoSlide> with WidgetsBindingObserver {
  VideoPlayerController? _controller;
  bool _failed = false;
  bool _muted = false;
  final _watch = Stopwatch();

  Video get v => widget.video;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    final url = v.hlsUrl;
    if (url == null) {
      _failed = true;
      return;
    }
    final c = VideoPlayerController.networkUrl(Uri.parse(url), formatHint: VideoFormat.hls);
    _controller = c;
    c.setLooping(true);
    c.initialize().then((_) {
      if (!mounted) return;
      setState(() {});
      if (widget.active) _play();
    }).catchError((_) {
      if (mounted) setState(() => _failed = true);
    });
  }

  @override
  void didUpdateWidget(VideoSlide old) {
    super.didUpdateWidget(old);
    if (widget.active && !old.active) _play();
    if (!widget.active && old.active) _pause(report: true);
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state != AppLifecycleState.resumed) _pause(report: true);
  }

  void _play() {
    final c = _controller;
    if (c == null || !c.value.isInitialized) return;
    c.play();
    _watch.start();
  }

  void _pause({bool report = false}) {
    _controller?.pause();
    _watch.stop();
    if (report && _watch.elapsedMilliseconds > 1000) {
      final ms = _watch.elapsedMilliseconds;
      _watch.reset();
      context.read<Session>().api.post('/videos/${v.id}/views', {'watch_ms': ms}).catchError((_) => <String, dynamic>{});
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _controller?.dispose();
    super.dispose();
  }

  Future<void> _toggleLike() async {
    final session = context.read<Session>();
    if (!session.signedIn) {
      context.push('/login?next=/video/${v.id}');
      return;
    }
    final next = !v.liked;
    setState(() {
      v.liked = next;
      v.stats.likes += next ? 1 : -1;
    });
    try {
      await (next ? session.api.put('/videos/${v.id}/like') : session.api.delete('/videos/${v.id}/like'));
    } catch (e) {
      if (!mounted) return;
      setState(() {
        v.liked = !next;
        v.stats.likes += next ? -1 : 1;
      });
      toast(context, errorText(e));
    }
  }

  Future<void> _toggleSave() async {
    final session = context.read<Session>();
    if (!session.signedIn) {
      context.push('/login?next=/video/${v.id}');
      return;
    }
    final next = !v.bookmarked;
    setState(() {
      v.bookmarked = next;
      v.stats.bookmarks += next ? 1 : -1;
    });
    try {
      await (next ? session.api.put('/videos/${v.id}/bookmark') : session.api.delete('/videos/${v.id}/bookmark'));
    } catch (_) {}
  }

  Future<void> _share() async {
    await Share.share('${v.caption ?? 'Watch this on Campora'} ${v.shareUrl}');
    if (mounted) {
      context.read<Session>().api.post('/videos/${v.id}/share', {'channel': 'other'}).catchError((_) => <String, dynamic>{});
    }
  }

  void _more() {
    final session = context.read<Session>();
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Brand.panel,
      builder: (ctx) => SafeArea(
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          ListTile(
            leading: const Icon(Icons.not_interested),
            title: const Text('Not interested'),
            onTap: () {
              Navigator.pop(ctx);
              if (session.signedIn) session.api.post('/videos/${v.id}/not-interested').catchError((_) => <String, dynamic>{});
              toast(context, "We'll show you less like this.");
            },
          ),
          ListTile(
            leading: const Icon(Icons.flag_outlined, color: Brand.danger),
            title: const Text('Report'),
            onTap: () {
              Navigator.pop(ctx);
              reportSheet(context, type: 'video', id: v.id);
            },
          ),
        ]),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final c = _controller;
    final ready = c != null && c.value.isInitialized && !_failed;
    final player = ready ? c : null;
    return GestureDetector(
      onTap: () {
        if (!ready) return;
        setState(() => player!.value.isPlaying ? _pause() : _play());
      },
      child: Stack(fit: StackFit.expand, children: [
        Container(color: Colors.black),
        if (ready)
          FittedBox(fit: BoxFit.cover, child: SizedBox(width: player!.value.size.width, height: player.value.size.height, child: VideoPlayer(player)))
        else if (v.thumbnailUrl != null)
          CachedNetworkImage(imageUrl: v.thumbnailUrl!, fit: BoxFit.cover, errorWidget: (_, __, ___) => const SizedBox()),
        if (!ready && !_failed) const Center(child: CircularProgressIndicator(color: Colors.white54)),
        if (player != null && !player.value.isPlaying) const Center(child: Icon(Icons.play_arrow_rounded, size: 72, color: Colors.white70)),
        const DecoratedBox(
          decoration: BoxDecoration(
            gradient: LinearGradient(begin: Alignment.center, end: Alignment.bottomCenter, colors: [Colors.transparent, Colors.black87]),
          ),
        ),
        Positioned(
          left: 14,
          right: 80,
          bottom: 18,
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            GestureDetector(
              onTap: () => context.push('/u/${v.creator.username}'),
              child: Row(children: [
                Avatar(user: v.creator, size: 36),
                const SizedBox(width: 8),
                Flexible(child: Text('@${v.creator.username}', overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w800))),
                Badges(user: v.creator),
              ]),
            ),
            if (v.isSponsored)
              Container(
                margin: const EdgeInsets.only(top: 6),
                padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                decoration: BoxDecoration(color: Colors.black54, borderRadius: BorderRadius.circular(6)),
                child: const Text('Sponsored', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700)),
              ),
            if (v.caption != null) ...[const SizedBox(height: 8), CaptionText(v.caption!)],
            const SizedBox(height: 8),
            Wrap(spacing: 6, runSpacing: 6, children: [
              if (v.university != null)
                ActionChip(
                  label: Text('🎓 ${v.university!.shortName}', style: const TextStyle(color: Brand.lime, fontSize: 12)),
                  onPressed: () => context.push('/campus/${v.university!.slug}'),
                  backgroundColor: Colors.black45,
                ),
              if (v.soundTitle != null) Chip(label: Text('♪ ${v.soundTitle}', style: const TextStyle(fontSize: 12)), backgroundColor: Colors.black45),
            ]),
          ]),
        ),
        Positioned(
          right: 8,
          bottom: 24,
          child: Column(children: [
            _RailButton(icon: v.liked ? Icons.favorite : Icons.favorite_border, color: v.liked ? const Color(0xFFFF4D6D) : Colors.white,
                label: compact(v.stats.likes), semantic: 'Like', onTap: _toggleLike),
            _RailButton(icon: Icons.chat_bubble_outline, label: compact(v.stats.comments), semantic: 'Comments',
                onTap: () => showCommentsSheet(context, v)),
            _RailButton(icon: v.bookmarked ? Icons.bookmark : Icons.bookmark_border, color: v.bookmarked ? Brand.lime : Colors.white,
                label: compact(v.stats.bookmarks), semantic: 'Save', onTap: _toggleSave),
            _RailButton(icon: Icons.reply, label: compact(v.stats.shares), semantic: 'Share', onTap: _share, mirror: true),
            _RailButton(icon: Icons.more_horiz, label: '', semantic: 'More', onTap: _more),
            if (ready)
              IconButton(
                tooltip: _muted ? 'Unmute' : 'Mute',
                icon: Icon(_muted ? Icons.volume_off : Icons.volume_up, size: 22),
                onPressed: () => setState(() {
                  _muted = !_muted;
                  player!.setVolume(_muted ? 0 : 1);
                }),
              ),
          ]),
        ),
      ]),
    );
  }
}

class _RailButton extends StatelessWidget {
  const _RailButton({required this.icon, required this.label, required this.onTap, required this.semantic, this.color = Colors.white, this.mirror = false});
  final IconData icon;
  final String label;
  final String semantic;
  final VoidCallback onTap;
  final Color color;
  final bool mirror;
  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 14),
        child: Semantics(
          button: true,
          label: semantic,
          child: InkWell(
            onTap: onTap,
            customBorder: const CircleBorder(),
            child: Column(children: [
              Container(
                width: 46,
                height: 46,
                decoration: const BoxDecoration(color: Colors.white24, shape: BoxShape.circle),
                child: Transform.flip(flipX: mirror, child: Icon(icon, color: color, size: 26)),
              ),
              if (label.isNotEmpty) Padding(padding: const EdgeInsets.only(top: 3), child: Text(label, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700))),
            ]),
          ),
        ),
      );
}

/// Caption with tappable #hashtags and @mentions.
class CaptionText extends StatelessWidget {
  const CaptionText(this.text, {super.key});
  final String text;
  @override
  Widget build(BuildContext context) {
    final parts = RegExp(r'(#[\p{L}\p{N}_]+|@[A-Za-z0-9_.]+)', unicode: true);
    final spans = <InlineSpan>[];
    var last = 0;
    for (final m in parts.allMatches(text)) {
      if (m.start > last) spans.add(TextSpan(text: text.substring(last, m.start)));
      final token = m.group(0)!;
      spans.add(WidgetSpan(
        alignment: PlaceholderAlignment.baseline,
        baseline: TextBaseline.alphabetic,
        child: GestureDetector(
          onTap: () => context.push(token.startsWith('#') ? '/tag/${token.substring(1).toLowerCase()}' : '/u/${token.substring(1).toLowerCase()}'),
          child: Text(token, style: const TextStyle(fontWeight: FontWeight.w800)),
        ),
      ));
      last = m.end;
    }
    if (last < text.length) spans.add(TextSpan(text: text.substring(last)));
    return Text.rich(TextSpan(children: spans), maxLines: 3, overflow: TextOverflow.ellipsis);
  }
}

Future<void> showCommentsSheet(BuildContext context, Video video) => showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Brand.panel,
      shape: const RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(20))),
      builder: (_) => FractionallySizedBox(heightFactor: 0.75, child: CommentsPanel(video: video)),
    );

class CommentsPanel extends StatefulWidget {
  const CommentsPanel({super.key, required this.video});
  final Video video;
  @override
  State<CommentsPanel> createState() => _CommentsPanelState();
}

class _CommentsPanelState extends State<CommentsPanel> {
  final _items = <Comment>[];
  final _input = TextEditingController();
  String? _cursor;
  bool _loading = true;
  bool _posting = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final api = context.read<Session>().api;
    try {
      final res = await api.get('/videos/${widget.video.id}/comments', query: {if (_cursor != null) 'cursor': _cursor});
      final list = (res['data'] as List).map((e) => Comment.fromJson(Map<String, dynamic>.from(e as Map)));
      if (!mounted) return;
      setState(() {
        _items.addAll(list);
        _cursor = (res['meta'] as Map?)?['next_cursor'] as String?;
      });
    } catch (e) {
      if (mounted) toast(context, errorText(e));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _post() async {
    final text = _input.text.trim();
    if (text.isEmpty) return;
    setState(() => _posting = true);
    try {
      final res = await context.read<Session>().api.post('/videos/${widget.video.id}/comments', {'body': text});
      if (!mounted) return;
      setState(() {
        _items.insert(0, Comment.fromJson(Map<String, dynamic>.from(res['data'] as Map)));
        widget.video.stats.comments++;
        _input.clear();
      });
    } catch (e) {
      if (mounted) toast(context, errorText(e));
    } finally {
      if (mounted) setState(() => _posting = false);
    }
  }

  @override
  void dispose() {
    _input.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final signedIn = context.watch<Session>().signedIn;
    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
      child: Column(children: [
        Padding(
          padding: const EdgeInsets.all(14),
          child: Text('${widget.video.stats.comments} comments', style: const TextStyle(fontWeight: FontWeight.w800)),
        ),
        Expanded(
          child: _loading
              ? const Center(child: CircularProgressIndicator())
              : _items.isEmpty
                  ? const Center(child: Text('Be the first to comment.', style: TextStyle(color: Brand.muted)))
                  : ListView.builder(
                      padding: const EdgeInsets.symmetric(horizontal: 14),
                      itemCount: _items.length + (_cursor != null ? 1 : 0),
                      itemBuilder: (context, i) {
                        if (i == _items.length) {
                          return TextButton(onPressed: _load, child: const Text('More comments'));
                        }
                        final c = _items[i];
                        return ListTile(
                          contentPadding: EdgeInsets.zero,
                          leading: Avatar(user: c.author, size: 34),
                          title: Text('@${c.author.username}', style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700)),
                          subtitle: Text(c.body ?? 'This comment was hidden.',
                              style: TextStyle(color: c.body == null ? Brand.muted : Colors.white, fontStyle: c.body == null ? FontStyle.italic : null)),
                          onLongPress: signedIn && c.body != null ? () => reportSheet(context, type: 'comment', id: c.id) : null,
                        );
                      },
                    ),
        ),
        SafeArea(
          top: false,
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 6, 12, 10),
            child: signedIn
                ? Row(children: [
                    Expanded(child: TextField(controller: _input, maxLength: 1000, decoration: const InputDecoration(hintText: 'Add a comment…', counterText: ''))),
                    IconButton(onPressed: _posting ? null : _post, icon: const Icon(Icons.send_rounded, color: Brand.lime), tooltip: 'Post'),
                  ])
                : FilledButton(onPressed: () => context.push('/login'), child: const Text('Log in to comment')),
          ),
        ),
      ]),
    );
  }
}

const reportReasons = {
  'harassment': 'Harassment',
  'bullying': 'Bullying',
  'non_consensual_recording': 'Filmed without consent',
  'private_information': 'Shares private information',
  'impersonation': 'Impersonation',
  'hate': 'Hate',
  'violence': 'Violence or threats',
  'sexual_content': 'Sexual content',
  'self_harm': 'Self-harm',
  'spam': 'Spam or scam',
  'copyright': 'Copyright',
  'misinformation': 'False information',
  'other': 'Something else',
};

Future<void> reportSheet(BuildContext context, {required String type, required String id}) async {
  final session = context.read<Session>();
  if (!session.signedIn) {
    context.push('/login');
    return;
  }
  final reason = await showModalBottomSheet<String>(
    context: context,
    backgroundColor: Brand.panel,
    isScrollControlled: true,
    builder: (ctx) => SafeArea(
      child: ListView(shrinkWrap: true, children: [
        const Padding(padding: EdgeInsets.all(16), child: Text('Why are you reporting this?', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16))),
        for (final e in reportReasons.entries) ListTile(title: Text(e.value), onTap: () => Navigator.pop(ctx, e.key)),
      ]),
    ),
  );
  if (reason == null || !context.mounted) return;
  try {
    await session.api.post('/reports', {'type': type, 'id': id, 'reason': reason});
    if (context.mounted) toast(context, 'Thanks — our moderators will review it.');
  } catch (e) {
    if (context.mounted) toast(context, errorText(e));
  }
}
