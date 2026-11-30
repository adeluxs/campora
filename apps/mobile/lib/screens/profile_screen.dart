import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';

import '../api/models.dart';
import '../state/session.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'feed_screen.dart';

class MyProfileScreen extends StatelessWidget {
  const MyProfileScreen({super.key});
  @override
  Widget build(BuildContext context) {
    final me = context.watch<Session>().me;
    if (me == null) return const Center(child: CircularProgressIndicator());
    return ProfileScreen(username: me.user.username, isTab: true);
  }
}

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key, required this.username, this.isTab = false});
  final String username;
  final bool isTab;
  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  int _version = 0;

  Future<(Profile, Paged<Video>, bool)> _load() async {
    final api = context.read<Session>().api;
    final p = Profile.fromJson(Map<String, dynamic>.from((await api.get('/users/${widget.username}'))['data'] as Map));
    final res = await api.get('/users/${widget.username}/videos');
    final vids = ((res['data'] as List?) ?? const []).map((e) => Video.fromJson(Map<String, dynamic>.from(e as Map))).toList();
    final meta = (res['meta'] as Map?) ?? const {};
    return (p, Paged(vids, meta['next_cursor'] as String?), meta['private'] == true);
  }

  @override
  Widget build(BuildContext context) {
    final session = context.watch<Session>();
    return Scaffold(
      appBar: AppBar(
        title: Text('@${widget.username}'),
        automaticallyImplyLeading: !widget.isTab,
        actions: [
          if (widget.isTab) IconButton(icon: const Icon(Icons.settings_outlined), tooltip: 'Settings', onPressed: () => context.push('/settings')),
          if (!widget.isTab && session.signedIn)
            PopupMenuButton<String>(
              onSelected: (v) async {
                if (v == 'report') {
                  final res = await session.api.get('/users/${widget.username}');
                  final id = (res['data'] as Map)['id'];
                  if (context.mounted) reportSheet(context, type: 'user', id: '$id');
                } else {
                  await session.api.put('/users/${widget.username}/$v');
                  if (context.mounted) toast(context, v == 'block' ? 'Blocked. You won’t see each other.' : 'Muted.');
                }
              },
              itemBuilder: (_) => const [
                PopupMenuItem(value: 'mute', child: Text('Mute')),
                PopupMenuItem(value: 'block', child: Text('Block')),
                PopupMenuItem(value: 'report', child: Text('Report')),
              ],
            ),
        ],
      ),
      body: Loader<(Profile, Paged<Video>, bool)>(
        key: ValueKey(_version),
        load: _load,
        builder: (context, data, reload) {
          final (p, videos, isPrivate) = data;
          final me = session.me;
          return RefreshIndicator(
            onRefresh: reload,
            child: ListView(padding: const EdgeInsets.fromLTRB(16, 8, 16, 32), children: [
              Center(child: Avatar(user: p.user, size: 92)),
              const SizedBox(height: 10),
              Center(
                child: Row(mainAxisSize: MainAxisSize.min, children: [
                  Text(p.user.name, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
                  Badges(user: p.user),
                ]),
              ),
              if (p.user.isVerifiedStudent && p.user.university != null)
                Center(
                  child: TextButton(onPressed: () => context.push('/campus/${p.user.university!.slug}'), child: Text('🎓 ${p.user.university!.shortName}')),
                ),
              const SizedBox(height: 8),
              Row(mainAxisAlignment: MainAxisAlignment.spaceEvenly, children: [
                _Stat('Following', p.stats.following),
                _Stat('Followers', p.stats.followers),
                _Stat('Likes', p.stats.likes),
              ]),
              if (p.bio != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(p.bio!, textAlign: TextAlign.center)),
              const SizedBox(height: 14),
              if (p.isSelf) ...[
                Wrap(alignment: WrapAlignment.center, spacing: 8, runSpacing: 8, children: [
                  OutlinedButton(onPressed: () => _editProfile(context, p).then((_) => setState(() => _version++)), child: const Text('Edit profile')),
                  OutlinedButton(onPressed: () => context.push('/studio'), child: const Text('Creator studio')),
                  if (!p.user.isVerifiedStudent) FilledButton.tonal(onPressed: () => context.push('/verify'), child: const Text('Verify student status')),
                ]),
              ] else
                _FollowButton(username: p.user.username, initial: p.following, signedIn: me != null),
              const SizedBox(height: 18),
              if (isPrivate) const Center(child: Text('🔒 This account is private.', style: TextStyle(color: Brand.muted))) else VideoGrid(videos: videos.items),
            ]),
          );
        },
      ),
    );
  }

  Future<void> _editProfile(BuildContext context, Profile p) async {
    final name = TextEditingController(text: p.user.name);
    final bio = TextEditingController(text: p.bio ?? '');
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Brand.panel,
      builder: (ctx) => Padding(
        padding: EdgeInsets.fromLTRB(20, 20, 20, MediaQuery.of(ctx).viewInsets.bottom + 20),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          TextField(controller: name, decoration: const InputDecoration(labelText: 'Name')),
          const SizedBox(height: 10),
          TextField(controller: bio, maxLength: 300, maxLines: 3, decoration: const InputDecoration(labelText: 'Bio')),
          FilledButton(
            onPressed: () async {
              final session = context.read<Session>();
              try {
                await session.api.patch('/me/profile', {'name': name.text.trim(), 'bio': bio.text.trim()});
                await session.refresh();
                if (ctx.mounted) Navigator.pop(ctx);
              } catch (e) {
                if (ctx.mounted) toast(ctx, errorText(e));
              }
            },
            child: const Text('Save'),
          ),
        ]),
      ),
    );
  }
}

class _Stat extends StatelessWidget {
  const _Stat(this.label, this.value);
  final String label;
  final int value;
  @override
  Widget build(BuildContext context) => Column(children: [
        Text(compact(value), style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
        Text(label, style: const TextStyle(color: Brand.muted, fontSize: 12)),
      ]);
}

class _FollowButton extends StatefulWidget {
  const _FollowButton({required this.username, required this.initial, required this.signedIn});
  final String username;
  final bool initial, signedIn;
  @override
  State<_FollowButton> createState() => _FollowButtonState();
}

class _FollowButtonState extends State<_FollowButton> {
  late bool following = widget.initial;
  bool busy = false;
  @override
  Widget build(BuildContext context) {
    final onPressed = busy
        ? null
        : () async {
            if (!widget.signedIn) {
              context.push('/login?next=/u/${widget.username}');
              return;
            }
            setState(() => busy = true);
            final api = context.read<Session>().api;
            try {
              await (following ? api.delete('/users/${widget.username}/follow') : api.put('/users/${widget.username}/follow'));
              setState(() => following = !following);
            } catch (e) {
              if (context.mounted) toast(context, errorText(e));
            } finally {
              if (mounted) setState(() => busy = false);
            }
          };
    return following
        ? OutlinedButton(onPressed: onPressed, child: const Text('Following'))
        : FilledButton(onPressed: onPressed, child: const Text('Follow'));
  }
}
