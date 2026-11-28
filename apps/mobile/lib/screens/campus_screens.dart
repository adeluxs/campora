import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';

import '../api/models.dart';
import '../state/session.dart';
import '../theme.dart';
import '../widgets/common.dart';
import 'discover_screen.dart';

List<T> _list<T>(dynamic raw, T Function(Map<String, dynamic>) f) =>
    ((raw as List?) ?? const []).map((e) => f(Map<String, dynamic>.from(e as Map))).toList();

class CampusListScreen extends StatefulWidget {
  const CampusListScreen({super.key});
  @override
  State<CampusListScreen> createState() => _CampusListScreenState();
}

class _CampusListScreenState extends State<CampusListScreen> {
  String _filter = '';

  @override
  Widget build(BuildContext context) {
    final api = context.read<Session>().api;
    final me = context.watch<Session>().me;
    return Scaffold(
      body: SafeArea(
        child: Loader<List<University>>(
          load: () async => _list((await api.get('/universities'))['data'], University.fromJson),
          builder: (context, unis, reload) {
            final shown = unis.where((u) => _filter.isEmpty || '${u.name} ${u.shortName} ${u.city}'.toLowerCase().contains(_filter)).toList();
            final mine = me?.user.university;
            return RefreshIndicator(
              onRefresh: reload,
              child: ListView(padding: const EdgeInsets.all(16), children: [
                const Text('CAMPUS', style: TextStyle(color: Brand.lime, fontWeight: FontWeight.w800, letterSpacing: 2, fontSize: 12)),
                const SizedBox(height: 4),
                const Text('Pick your campus', style: TextStyle(fontSize: 28, fontWeight: FontWeight.w800, letterSpacing: -0.8)),
                const SizedBox(height: 14),
                if (mine != null)
                  Card(
                    child: ListTile(
                      leading: const Icon(Icons.school, color: Brand.lime),
                      title: Text('Your campus · ${mine.shortName}'),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () => context.push('/campus/${mine.slug}'),
                    ),
                  ),
                const SizedBox(height: 10),
                TextField(decoration: const InputDecoration(hintText: 'Search universities and polytechnics', prefixIcon: Icon(Icons.search)),
                    onChanged: (v) => setState(() => _filter = v.trim().toLowerCase())),
                const SizedBox(height: 10),
                for (final u in shown)
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: CampusMark(text: u.shortName),
                    title: Text(u.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                    subtitle: Text([u.city, u.state].whereType<String>().join(', '), style: const TextStyle(color: Brand.muted)),
                    onTap: () => context.push('/campus/${u.slug}'),
                  ),
                const SizedBox(height: 10),
                OutlinedButton.icon(onPressed: () => context.push('/events'), icon: const Icon(Icons.event), label: const Text('Campus Radar — all events')),
              ]),
            );
          },
        ),
      ),
    );
  }
}

class CampusMark extends StatelessWidget {
  const CampusMark({super.key, required this.text, this.size = 48});
  final String text;
  final double size;
  @override
  Widget build(BuildContext context) => Container(
        width: size,
        height: size,
        alignment: Alignment.center,
        padding: const EdgeInsets.all(3),
        decoration: BoxDecoration(gradient: const LinearGradient(colors: [Brand.lime, Color(0xFF7B963F)]), borderRadius: BorderRadius.circular(size * 0.27)),
        child: FittedBox(child: Text(text, style: const TextStyle(color: Brand.ink, fontWeight: FontWeight.w900))),
      );
}

class CampusScreen extends StatelessWidget {
  const CampusScreen({super.key, required this.slug});
  final String slug;

  @override
  Widget build(BuildContext context) {
    final api = context.read<Session>().api;
    return Scaffold(
      appBar: AppBar(),
      body: Loader<Map<String, dynamic>>(
        load: () async {
          final page = Map<String, dynamic>.from((await api.get('/universities/$slug'))['data'] as Map);
          final feed = await api.videos('/universities/$slug/feed');
          return {...page, 'latest': feed.items};
        },
        builder: (context, d, reload) {
          final u = University.fromJson(Map<String, dynamic>.from(d['university'] as Map));
          final creators = _list(d['creators'], UserSummary.fromJson);
          final events = _list(d['events'], CampusEvent.fromJson);
          final challenges = _list(d['challenges'], Challenge.fromJson);
          final viewer = d['viewer'] as Map?;
          return RefreshIndicator(
            onRefresh: reload,
            child: ListView(padding: const EdgeInsets.fromLTRB(16, 0, 16, 32), children: [
              Row(children: [
                CampusMark(text: u.shortName, size: 72),
                const SizedBox(width: 14),
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text(u.name, style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800, letterSpacing: -0.5)),
                    Text('${compact(u.verifiedStudents ?? 0)} verified students · ${compact(u.videos ?? 0)} videos', style: const TextStyle(color: Brand.muted)),
                  ]),
                ),
              ]),
              const SizedBox(height: 12),
              if (viewer != null && viewer['is_member'] != true)
                OutlinedButton(onPressed: () => context.push('/verify'), child: const Text('I study here — verify')),
              const SectionTitle('Campus spotlight'),
              VideoGrid(videos: _list(d['trending'], Video.fromJson), empty: 'No trending videos yet — be the first to post.'),
              if (creators.isNotEmpty) ...[const SectionTitle('Student creators'), CreatorChips(users: creators)],
              if (challenges.isNotEmpty) ...[const SectionTitle('Campus battles & challenges'), for (final c in challenges) ChallengeCard(challenge: c)],
              const SectionTitle('Events'),
              if (events.isEmpty) const Text('No upcoming events.', style: TextStyle(color: Brand.muted)),
              for (final e in events) EventTile(event: e),
              const SectionTitle('Latest from campus'),
              VideoGrid(videos: (d['latest'] as List).cast<Video>()),
            ]),
          );
        },
      ),
    );
  }
}

class EventTile extends StatelessWidget {
  const EventTile({super.key, required this.event});
  final CampusEvent event;
  @override
  Widget build(BuildContext context) => Card(
        margin: const EdgeInsets.only(bottom: 8),
        child: ListTile(
          title: Text(event.title, style: const TextStyle(fontWeight: FontWeight.w700)),
          subtitle: Text([shortDate(event.startsAt), event.venue, event.university?.shortName].whereType<String>().join(' · ')),
          trailing: Chip(label: Text(event.category.replaceAll('_', ' '), style: const TextStyle(fontSize: 11))),
        ),
      );
}

class EventsScreen extends StatelessWidget {
  const EventsScreen({super.key});
  @override
  Widget build(BuildContext context) {
    final session = context.watch<Session>();
    return Scaffold(
      appBar: AppBar(title: const Text('Campus Radar')),
      floatingActionButton: session.signedIn
          ? FloatingActionButton.extended(onPressed: () => _submitEvent(context), icon: const Icon(Icons.add), label: const Text('Submit event'))
          : null,
      body: Loader<List<CampusEvent>>(
        load: () async => _list((await session.api.get('/events'))['data'], CampusEvent.fromJson),
        builder: (context, events, reload) => RefreshIndicator(
          onRefresh: reload,
          child: events.isEmpty
              ? ListView(children: const [Padding(padding: EdgeInsets.all(40), child: Center(child: Text('No upcoming events yet.')))])
              : ListView(padding: const EdgeInsets.all(16), children: [for (final e in events) EventTile(event: e)]),
        ),
      ),
    );
  }

  Future<void> _submitEvent(BuildContext context) async {
    final title = TextEditingController();
    final venue = TextEditingController();
    DateTime? when;
    var category = 'other';
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Brand.panel,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setState) => Padding(
          padding: EdgeInsets.fromLTRB(20, 20, 20, MediaQuery.of(ctx).viewInsets.bottom + 20),
          child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            const Text('Submit an event', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
            const SizedBox(height: 12),
            TextField(controller: title, decoration: const InputDecoration(labelText: 'Title')),
            const SizedBox(height: 10),
            TextField(controller: venue, decoration: const InputDecoration(labelText: 'Venue')),
            const SizedBox(height: 10),
            DropdownButtonFormField<String>(
              initialValue: category,
              decoration: const InputDecoration(labelText: 'Category'),
              items: [
                for (final c in ['concert', 'sports', 'talent_show', 'celebration', 'organization', 'announcement', 'competition', 'other'])
                  DropdownMenuItem(value: c, child: Text(c.replaceAll('_', ' '))),
              ],
              onChanged: (v) => category = v ?? 'other',
            ),
            const SizedBox(height: 10),
            OutlinedButton(
              onPressed: () async {
                final d = await showDatePicker(context: ctx, firstDate: DateTime.now(), lastDate: DateTime.now().add(const Duration(days: 365)));
                if (d == null || !ctx.mounted) return;
                final t = await showTimePicker(context: ctx, initialTime: const TimeOfDay(hour: 18, minute: 0));
                if (t == null) return;
                setState(() => when = DateTime(d.year, d.month, d.day, t.hour, t.minute));
              },
              child: Text(when == null ? 'Pick date & time' : shortDate(when!)),
            ),
            const SizedBox(height: 14),
            FilledButton(
              onPressed: () async {
                try {
                  await context.read<Session>().api.post('/events', {
                    'title': title.text.trim(),
                    'venue': venue.text.trim(),
                    'category': category,
                    'starts_at': when?.toUtc().toIso8601String(),
                    'university_id': context.read<Session>().me?.user.university?.id,
                  });
                  if (ctx.mounted) Navigator.pop(ctx);
                  if (context.mounted) toast(context, 'Submitted — it appears once approved.');
                } catch (e) {
                  if (ctx.mounted) toast(ctx, errorText(e));
                }
              },
              child: const Text('Submit for review'),
            ),
          ]),
        ),
      ),
    );
  }
}

class ChallengeScreen extends StatelessWidget {
  const ChallengeScreen({super.key, required this.slug});
  final String slug;
  @override
  Widget build(BuildContext context) {
    final session = context.read<Session>();
    return Scaffold(
      appBar: AppBar(),
      body: Loader<Map<String, dynamic>>(
        load: () async => Map<String, dynamic>.from((await session.api.get('/challenges/$slug'))['data'] as Map),
        builder: (context, d, reload) {
          final c = Challenge.fromJson(Map<String, dynamic>.from(d['challenge'] as Map));
          final board = Map<String, dynamic>.from(d['leaderboard'] as Map);
          final entries = (board['entries'] as List).cast<Map>();
          return ListView(padding: const EdgeInsets.fromLTRB(16, 0, 16, 32), children: [
            Text('${c.type.replaceAll('_', ' ').toUpperCase()} CHALLENGE', style: const TextStyle(color: Brand.lime, fontWeight: FontWeight.w800, fontSize: 12, letterSpacing: 1.5)),
            const SizedBox(height: 6),
            Text(c.title, style: const TextStyle(fontSize: 26, fontWeight: FontWeight.w800)),
            const SizedBox(height: 8),
            Text(c.description),
            const SizedBox(height: 8),
            Text('Post with #${c.hashtag}${c.studentsOnly ? ' · verified students only' : ''}', style: const TextStyle(color: Brand.muted)),
            if (c.prize != null) Padding(padding: const EdgeInsets.only(top: 8), child: Text('🏆 ${c.prize}', style: const TextStyle(color: Brand.lime))),
            if (c.isOpen) ...[
              const SizedBox(height: 14),
              FilledButton(onPressed: () => _enter(context, slug, reload), child: const Text('Enter one of your videos')),
            ],
            if (c.rules != null) ...[const SectionTitle('Rules'), Text(c.rules!)],
            const SectionTitle('Leaderboard'),
            Text('Scored transparently: ${board['formula']}', style: const TextStyle(color: Brand.muted, fontSize: 12)),
            const SizedBox(height: 8),
            if (entries.isEmpty) const Text('No entries yet.', style: TextStyle(color: Brand.muted)),
            for (final e in entries)
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: Text('${e['position']}', style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w900, color: Brand.lime)),
                title: Text('@${(e['creator'] as Map)['username']}'),
                trailing: Text((e['score'] as num).toStringAsFixed(1), style: const TextStyle(fontWeight: FontWeight.w800)),
                onTap: () => context.push('/video/${(e['video'] as Map)['id']}'),
              ),
          ]);
        },
      ),
    );
  }

  Future<void> _enter(BuildContext context, String slug, Future<void> Function() reload) async {
    final session = context.read<Session>();
    if (!session.signedIn) {
      context.push('/login');
      return;
    }
    final res = await session.api.get('/me/videos', query: {'status': 'published'});
    final videos = ((res['data'] as List?) ?? const []).map((e) => Video.fromJson(Map<String, dynamic>.from(e as Map))).toList();
    if (!context.mounted) return;
    if (videos.isEmpty) {
      toast(context, 'Publish a video first, then enter it here.');
      return;
    }
    final picked = await showModalBottomSheet<Video>(
      context: context,
      backgroundColor: Brand.panel,
      builder: (ctx) => SafeArea(
        child: ListView(shrinkWrap: true, children: [
          for (final v in videos) ListTile(title: Text(v.caption ?? 'Untitled', maxLines: 1, overflow: TextOverflow.ellipsis), onTap: () => Navigator.pop(ctx, v)),
        ]),
      ),
    );
    if (picked == null) return;
    try {
      await session.api.post('/challenges/$slug/entries', {'video_id': picked.id});
      if (context.mounted) toast(context, "You're in! Good luck 🎉");
      await reload();
    } catch (e) {
      if (context.mounted) toast(context, errorText(e));
    }
  }
}
