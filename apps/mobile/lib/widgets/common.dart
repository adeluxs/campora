import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../api/api_client.dart';
import '../api/models.dart';
import '../theme.dart';

String compact(int n) {
  if (n < 1000) return '$n';
  if (n < 1000000) return '${(n / 1000).toStringAsFixed(n < 10000 ? 1 : 0).replaceAll('.0', '')}K';
  return '${(n / 1000000).toStringAsFixed(1).replaceAll('.0', '')}M';
}

String shortDate(DateTime d) {
  const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  final h = d.hour % 12 == 0 ? 12 : d.hour % 12;
  final m = d.minute.toString().padLeft(2, '0');
  return '${d.day} ${months[d.month - 1]} · $h:$m ${d.hour < 12 ? 'am' : 'pm'}';
}

String errorText(Object e) => e is ApiException ? e.firstFieldError : 'Something went wrong. Please try again.';

void toast(BuildContext context, String message) =>
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(message), behavior: SnackBarBehavior.floating));

class Avatar extends StatelessWidget {
  const Avatar({super.key, required this.user, this.size = 40});
  final UserSummary user;
  final double size;

  @override
  Widget build(BuildContext context) {
    final initials = user.name.trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty).take(2).map((p) => p[0]).join().toUpperCase();
    final fallback = Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: const BoxDecoration(shape: BoxShape.circle, gradient: LinearGradient(colors: [Brand.lavender, Color(0xFF7650BD)])),
      child: Text(initials.isEmpty ? '?' : initials, style: TextStyle(color: Brand.ink, fontWeight: FontWeight.w700, fontSize: size * 0.36)),
    );
    final url = user.avatarUrl;
    if (url == null) return fallback;
    return ClipOval(
      child: CachedNetworkImage(imageUrl: url, width: size, height: size, fit: BoxFit.cover, errorWidget: (_, __, ___) => fallback),
    );
  }
}

class Badges extends StatelessWidget {
  const Badges({super.key, required this.user});
  final UserSummary user;

  @override
  Widget build(BuildContext context) {
    final uni = user.university;
    return Row(mainAxisSize: MainAxisSize.min, children: [
      if (user.isVerifiedCreator)
        const Padding(padding: EdgeInsets.only(left: 4), child: Icon(Icons.verified, size: 16, color: Brand.lavender, semanticLabel: 'Verified creator')),
      if (user.isVerifiedStudent && uni != null)
        Container(
          margin: const EdgeInsets.only(left: 6),
          padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 1),
          decoration: BoxDecoration(color: Brand.lime, borderRadius: BorderRadius.circular(99)),
          child: Text(uni.shortName, semanticsLabel: 'Verified student at ${uni.shortName}',
              style: const TextStyle(color: Brand.ink, fontSize: 10, fontWeight: FontWeight.w800)),
        ),
    ]);
  }
}

/// Three-column grid of video thumbnails.
class VideoGrid extends StatelessWidget {
  const VideoGrid({super.key, required this.videos, this.empty = 'No videos yet.'});
  final List<Video> videos;
  final String empty;

  @override
  Widget build(BuildContext context) {
    if (videos.isEmpty) {
      return Padding(padding: const EdgeInsets.all(32), child: Center(child: Text(empty, style: const TextStyle(color: Brand.muted))));
    }
    return GridView.builder(
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      padding: EdgeInsets.zero,
      gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(crossAxisCount: 3, childAspectRatio: 9 / 16, crossAxisSpacing: 4, mainAxisSpacing: 4),
      itemCount: videos.length,
      itemBuilder: (context, i) {
        final v = videos[i];
        return GestureDetector(
          onTap: () => context.push('/video/${v.id}'),
          child: ClipRRect(
            borderRadius: BorderRadius.circular(10),
            child: Stack(fit: StackFit.expand, children: [
              Container(color: Brand.panel2),
              if (v.thumbnailUrl != null)
                CachedNetworkImage(imageUrl: v.thumbnailUrl!, fit: BoxFit.cover, errorWidget: (_, __, ___) => const SizedBox()),
              Positioned(
                left: 6,
                bottom: 6,
                child: Row(children: [
                  const Icon(Icons.play_arrow, size: 14, color: Colors.white),
                  Text(compact(v.stats.views), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700, shadows: [Shadow(blurRadius: 4)])),
                ]),
              ),
              if (v.isSponsored)
                Positioned(top: 6, left: 6, child: _Tag('Sponsored')),
            ]),
          ),
        );
      },
    );
  }
}

class _Tag extends StatelessWidget {
  const _Tag(this.text);
  final String text;
  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
        decoration: BoxDecoration(color: Colors.black54, borderRadius: BorderRadius.circular(6)),
        child: Text(text, style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w700)),
      );
}

class SectionTitle extends StatelessWidget {
  const SectionTitle(this.text, {super.key});
  final String text;
  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(0, 22, 0, 10),
        child: Text(text, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800, letterSpacing: -0.4)),
      );
}

class ErrorRetry extends StatelessWidget {
  const ErrorRetry({super.key, required this.error, required this.onRetry});
  final Object error;
  final VoidCallback onRetry;
  @override
  Widget build(BuildContext context) => Center(
        child: Padding(
          padding: const EdgeInsets.all(28),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            const Icon(Icons.wifi_off_rounded, size: 40, color: Brand.muted),
            const SizedBox(height: 12),
            Text(errorText(error), textAlign: TextAlign.center),
            const SizedBox(height: 16),
            OutlinedButton(onPressed: onRetry, child: const Text('Try again')),
          ]),
        ),
      );
}

/// Loads data once and shows loading / error / content states.
class Loader<T> extends StatefulWidget {
  const Loader({super.key, required this.load, required this.builder});
  final Future<T> Function() load;
  final Widget Function(BuildContext context, T data, Future<void> Function() reload) builder;

  @override
  State<Loader<T>> createState() => _LoaderState<T>();
}

class _LoaderState<T> extends State<Loader<T>> {
  late Future<T> _future = widget.load();

  Future<void> _reload() async {
    final f = widget.load();
    setState(() => _future = f);
    try {
      await f;
    } catch (_) {
      // Shown by the FutureBuilder.
    }
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<T>(
        future: _future,
        builder: (context, snap) {
          if (snap.hasError) return ErrorRetry(error: snap.error!, onRetry: _reload);
          if (!snap.hasData) return const Center(child: CircularProgressIndicator());
          return widget.builder(context, snap.data as T, _reload);
        },
      );
}

class UserTile extends StatelessWidget {
  const UserTile({super.key, required this.user});
  final UserSummary user;
  @override
  Widget build(BuildContext context) => ListTile(
        contentPadding: EdgeInsets.zero,
        leading: Avatar(user: user),
        title: Row(children: [Flexible(child: Text('@${user.username}', overflow: TextOverflow.ellipsis)), Badges(user: user)]),
        subtitle: Text(user.name, style: const TextStyle(color: Brand.muted)),
        onTap: () => context.push('/u/${user.username}'),
      );
}

class CreatorChips extends StatelessWidget {
  const CreatorChips({super.key, required this.users});
  final List<UserSummary> users;
  @override
  Widget build(BuildContext context) => SizedBox(
        height: 128,
        child: ListView.separated(
          scrollDirection: Axis.horizontal,
          itemCount: users.length,
          separatorBuilder: (_, __) => const SizedBox(width: 10),
          itemBuilder: (context, i) {
            final u = users[i];
            return GestureDetector(
              onTap: () => context.push('/u/${u.username}'),
              child: Container(
                width: 104,
                padding: const EdgeInsets.all(10),
                decoration: BoxDecoration(color: Brand.panel, borderRadius: BorderRadius.circular(16)),
                child: Column(mainAxisAlignment: MainAxisAlignment.center, children: [
                  Avatar(user: u, size: 52),
                  const SizedBox(height: 8),
                  Text('@${u.username}', maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                  Badges(user: u),
                ]),
              ),
            );
          },
        ),
      );
}
