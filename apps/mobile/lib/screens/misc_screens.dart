import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api/models.dart';
import '../config.dart';
import '../services/push.dart';
import '../state/session.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'feed_screen.dart';

class VideoScreen extends StatelessWidget {
  const VideoScreen({super.key, required this.id});
  final String id;
  @override
  Widget build(BuildContext context) {
    final api = context.read<Session>().api;
    return Scaffold(
      backgroundColor: Colors.black,
      extendBodyBehindAppBar: true,
      appBar: AppBar(backgroundColor: Colors.transparent),
      body: Loader<Video>(load: () => api.video(id), builder: (context, v, _) => VerticalFeed(source: '/feed/for-you', initial: [v])),
    );
  }
}

class NotificationsScreen extends StatelessWidget {
  const NotificationsScreen({super.key});

  static (IconData, String) describe(AppNotification n) {
    final who = (n.data['actor'] as Map?)?['username'];
    final actor = who == null ? 'Someone' : '@$who';
    return switch (n.kind) {
      'new_follower' => (Icons.person_add_alt, '$actor started following you'),
      'video_liked' => (Icons.favorite, '$actor liked your video'),
      'video_commented' => (Icons.chat_bubble, '$actor commented: ${n.data['excerpt'] ?? ''}'),
      'comment_replied' => (Icons.reply, '$actor replied to your comment'),
      'verification_approved' => (Icons.school, 'You\'re a verified student at ${n.data['university'] ?? 'your campus'} 🎓'),
      'verification_needs_resubmission' => (Icons.badge_outlined, 'Your verification needs a new photo: ${n.data['reason'] ?? ''}'),
      'verification_rejected' => (Icons.badge_outlined, 'Verification not approved: ${n.data['reason'] ?? ''}'),
      'verification_expired' => (Icons.badge_outlined, 'Your student verification expired — verify again'),
      'video_removed' => (Icons.block, 'A video was removed: ${n.data['reason'] ?? ''}'),
      'comment_hidden' => (Icons.block, 'A comment was hidden: ${n.data['reason'] ?? ''}'),
      'event_approved' => (Icons.event_available, '${n.data['title'] ?? 'Your event'} is now on Campus Radar'),
      'event_rejected' => (Icons.event_busy, 'Your event wasn\'t approved: ${n.data['note'] ?? ''}'),
      'appeal_overturned' => (Icons.gavel, 'Your appeal was accepted'),
      'appeal_upheld' => (Icons.gavel, 'Your appeal was reviewed: decision stands'),
      'account_restricted' => (Icons.warning_amber, 'Your account is temporarily restricted: ${n.data['reason'] ?? ''}'),
      _ => (Icons.notifications_none, n.kind.replaceAll('_', ' ')),
    };
  }

  @override
  Widget build(BuildContext context) {
    final api = context.read<Session>().api;
    return Scaffold(
      appBar: AppBar(title: const Text('Notifications')),
      body: Loader<List<AppNotification>>(
        load: () async {
          final res = await api.get('/notifications');
          await api.post('/notifications/read');
          return ((res['data'] as List?) ?? const []).map((e) => AppNotification.fromJson(Map<String, dynamic>.from(e as Map))).toList();
        },
        builder: (context, items, reload) => RefreshIndicator(
          onRefresh: reload,
          child: items.isEmpty
              ? ListView(children: const [Padding(padding: EdgeInsets.all(40), child: Center(child: Text('No notifications yet.')))])
              : ListView.separated(
                  itemCount: items.length,
                  separatorBuilder: (_, __) => const Divider(height: 1, color: Color(0x14FFFFFF)),
                  itemBuilder: (context, i) {
                    final n = items[i];
                    final (icon, text) = describe(n);
                    final videoId = n.data['video_id'];
                    final username = (n.data['actor'] as Map?)?['username'];
                    return ListTile(
                      leading: Icon(icon, color: n.read ? Brand.muted : Brand.lime),
                      title: Text(text, maxLines: 2, overflow: TextOverflow.ellipsis),
                      subtitle: Text(shortDate(n.createdAt), style: const TextStyle(color: Brand.muted, fontSize: 12)),
                      onTap: () {
                        if (videoId != null) {
                          context.push('/video/$videoId');
                        } else if (n.kind == 'new_follower' && username != null) {
                          context.push('/u/$username');
                        } else if (n.kind.startsWith('verification')) {
                          context.push('/verify');
                        }
                      },
                    );
                  },
                ),
        ),
      ),
    );
  }
}

class StudioScreen extends StatefulWidget {
  const StudioScreen({super.key});
  @override
  State<StudioScreen> createState() => _StudioScreenState();
}

class _StudioScreenState extends State<StudioScreen> {
  int _days = 28;

  @override
  Widget build(BuildContext context) {
    final api = context.read<Session>().api;
    return Scaffold(
      appBar: AppBar(title: const Text('Creator studio')),
      body: Loader<Map<String, dynamic>>(
        key: ValueKey(_days),
        load: () async => Map<String, dynamic>.from((await api.get('/me/studio', query: {'days': _days}))['data'] as Map),
        builder: (context, d, reload) {
          final t = Map<String, dynamic>.from(d['totals'] as Map);
          final daily = (d['daily_views'] as List).cast<Map>();
          final maxPlays = daily.fold<int>(1, (m, e) => (e['plays'] as num).toInt() > m ? (e['plays'] as num).toInt() : m);
          final top = ((d['top_videos'] as List?) ?? const []).map((e) => Video.fromJson(Map<String, dynamic>.from(e as Map))).toList();
          final kpis = {
            'Views': t['views'], 'Unique viewers': t['unique_viewers'], 'New followers': t['new_followers'], 'Likes': t['likes'],
            'Comments': t['comments'], 'Shares': t['shares'], 'Engagement': '${t['engagement_rate']}%', 'Completion': '${t['completion_rate']}%',
          };
          return RefreshIndicator(
            onRefresh: reload,
            child: ListView(padding: const EdgeInsets.all(16), children: [
              SegmentedButton<int>(
                segments: const [ButtonSegment(value: 7, label: Text('7 days')), ButtonSegment(value: 28, label: Text('28 days')), ButtonSegment(value: 90, label: Text('90 days'))],
                selected: {_days},
                onSelectionChanged: (s) => setState(() => _days = s.first),
              ),
              const SizedBox(height: 14),
              GridView.count(
                crossAxisCount: 2,
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                childAspectRatio: 2.2,
                mainAxisSpacing: 8,
                crossAxisSpacing: 8,
                children: [
                  for (final e in kpis.entries)
                    Container(
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(color: Brand.panel, borderRadius: BorderRadius.circular(14)),
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisAlignment: MainAxisAlignment.center, children: [
                        Text(e.key, style: const TextStyle(color: Brand.muted, fontSize: 12)),
                        Text(e.value is num ? compact((e.value as num).toInt()) : '${e.value}', style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
                      ]),
                    ),
                ],
              ),
              const SectionTitle('Daily views'),
              SizedBox(
                height: 120,
                child: daily.isEmpty
                    ? const Center(child: Text('No views in this period yet.', style: TextStyle(color: Brand.muted)))
                    : Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
                        for (final e in daily)
                          Expanded(
                            child: Container(
                              margin: const EdgeInsets.symmetric(horizontal: 1),
                              height: 120 * ((e['plays'] as num) / maxPlays),
                              decoration: const BoxDecoration(color: Brand.lavender, borderRadius: BorderRadius.vertical(top: Radius.circular(3))),
                            ),
                          ),
                      ]),
              ),
              const SectionTitle('Best-performing videos'),
              VideoGrid(videos: top),
              const SizedBox(height: 14),
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: const Icon(Icons.gavel),
                title: const Text('Moderation decisions & appeals'),
                trailing: const Icon(Icons.chevron_right),
                onTap: () => _decisions(context),
              ),
            ]),
          );
        },
      ),
    );
  }

  Future<void> _decisions(BuildContext context) async {
    final api = context.read<Session>().api;
    final res = await api.get('/me/moderation-decisions');
    final items = ((res['data'] as List?) ?? const []).cast<Map>();
    if (!context.mounted) return;
    await showModalBottomSheet<void>(
      context: context,
      backgroundColor: Brand.panel,
      isScrollControlled: true,
      builder: (ctx) => FractionallySizedBox(
        heightFactor: 0.7,
        child: items.isEmpty
            ? const Center(child: Text('No moderation decisions. Keep it up 👏'))
            : ListView(padding: const EdgeInsets.all(16), children: [
                for (final a in items)
                  Card(
                    margin: const EdgeInsets.only(bottom: 10),
                    child: Padding(
                      padding: const EdgeInsets.all(12),
                      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                        Text('${a['action']} · ${a['target_type']}', style: const TextStyle(fontWeight: FontWeight.w800)),
                        Text('${a['reason'] ?? ''}'),
                        const SizedBox(height: 6),
                        if (a['appeal'] != null)
                          Text('Appeal: ${(a['appeal'] as Map)['status']}', style: const TextStyle(color: Brand.lime))
                        else
                          TextButton(
                            onPressed: () async {
                              final msg = await _ask(ctx, 'Why should this be reconsidered?');
                              if (msg == null) return;
                              try {
                                await api.post('/appeals/${a['id']}', {'message': msg});
                                if (ctx.mounted) toast(ctx, 'Appeal sent. A different moderator will review it.');
                              } catch (e) {
                                if (ctx.mounted) toast(ctx, errorText(e));
                              }
                            },
                            child: const Text('Appeal'),
                          ),
                      ]),
                    ),
                  ),
              ]),
      ),
    );
  }

  Future<String?> _ask(BuildContext context, String title) {
    final c = TextEditingController();
    return showDialog<String>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(title),
        content: TextField(controller: c, maxLines: 4, maxLength: 1000),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(ctx, c.text.trim().length >= 10 ? c.text.trim() : null), child: const Text('Send')),
        ],
      ),
    );
  }
}

class SettingsScreen extends StatefulWidget {
  const SettingsScreen({super.key});
  @override
  State<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends State<SettingsScreen> {
  Future<void> _set(String key, Object value) async {
    final session = context.read<Session>();
    try {
      await session.api.patch('/me/settings', {key: value});
      await session.refresh();
    } catch (e) {
      if (mounted) toast(context, errorText(e));
    }
  }

  Future<void> _open(String path) => launchUrl(Uri.parse('${AppConfig.siteUrl}$path'), mode: LaunchMode.externalApplication);

  @override
  Widget build(BuildContext context) {
    final session = context.watch<Session>();
    final s = session.me?.settings ?? const {};
    return Scaffold(
      appBar: AppBar(title: const Text('Settings')),
      body: ListView(children: [
        SwitchListTile(value: s['is_private'] == true, onChanged: (v) => _set('is_private', v), title: const Text('Private account'),
            subtitle: const Text('Only followers see your videos')),
        SwitchListTile(value: s['show_in_campus_directory'] == true, onChanged: (v) => _set('show_in_campus_directory', v),
            title: const Text('Appear in campus directory'), subtitle: const Text('Verified students at your campus can find you')),
        ListTile(
          title: const Text('Who can comment'),
          trailing: DropdownButton<String>(
            value: '${s['comment_permission'] ?? 'everyone'}',
            underline: const SizedBox(),
            items: const [
              DropdownMenuItem(value: 'everyone', child: Text('Everyone')),
              DropdownMenuItem(value: 'followers', child: Text('Followers')),
              DropdownMenuItem(value: 'nobody', child: Text('No one')),
            ],
            onChanged: (v) => v == null ? null : _set('comment_permission', v),
          ),
        ),
        const Divider(),
        ListTile(leading: const Icon(Icons.rule), title: const Text('Community Guidelines'), onTap: () => _open('/legal/community-guidelines')),
        ListTile(leading: const Icon(Icons.description_outlined), title: const Text('Terms of Service'), onTap: () => _open('/legal/terms')),
        ListTile(leading: const Icon(Icons.privacy_tip_outlined), title: const Text('Privacy Policy'), onTap: () => _open('/legal/privacy')),
        ListTile(leading: const Icon(Icons.help_outline), title: const Text('Help & Support'), onTap: () => _open('/support')),
        const Divider(),
        ListTile(
          leading: const Icon(Icons.logout),
          title: const Text('Log out'),
          onTap: () async {
            await PushService.unregister(session.api);
            await session.logout();
            if (context.mounted) context.go('/');
          },
        ),
        ListTile(
          leading: const Icon(Icons.delete_forever, color: Brand.danger),
          title: const Text('Delete account', style: TextStyle(color: Brand.danger)),
          onTap: () => _delete(context),
        ),
      ]),
    );
  }

  Future<void> _delete(BuildContext context) async {
    final pw = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Delete your account?'),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          const Text('Your profile is anonymised and your videos are removed. This cannot be undone.'),
          const SizedBox(height: 10),
          TextField(controller: pw, obscureText: true, decoration: const InputDecoration(labelText: 'Password')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(style: FilledButton.styleFrom(backgroundColor: Brand.danger), onPressed: () => Navigator.pop(ctx, true), child: const Text('Delete')),
        ],
      ),
    );
    if (ok != true || !context.mounted) return;
    final session = context.read<Session>();
    try {
      await session.api.delete('/me', {'password': pw.text, 'confirm': true});
      await session.logout();
      if (context.mounted) context.go('/');
    } catch (e) {
      if (context.mounted) toast(context, errorText(e));
    }
  }
}
