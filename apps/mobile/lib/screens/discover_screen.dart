import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';

import '../api/models.dart';
import '../state/session.dart';
import '../theme.dart';
import '../widgets/common.dart';

class DiscoverScreen extends StatefulWidget {
  const DiscoverScreen({super.key});
  @override
  State<DiscoverScreen> createState() => _DiscoverScreenState();
}

class _DiscoverScreenState extends State<DiscoverScreen> {
  final _q = TextEditingController();
  String _query = '';

  List<T> _list<T>(dynamic raw, T Function(Map<String, dynamic>) f) =>
      ((raw as List?) ?? const []).map((e) => f(Map<String, dynamic>.from(e as Map))).toList();

  @override
  Widget build(BuildContext context) {
    final api = context.read<Session>().api;
    return Scaffold(
      body: SafeArea(
        child: Column(children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
            child: TextField(
              controller: _q,
              textInputAction: TextInputAction.search,
              decoration: InputDecoration(
                hintText: 'Search creators, campuses, hashtags',
                prefixIcon: const Icon(Icons.search),
                suffixIcon: _query.isEmpty ? null : IconButton(icon: const Icon(Icons.close), onPressed: () => setState(() {
                      _q.clear();
                      _query = '';
                    })),
              ),
              onSubmitted: (v) => setState(() => _query = v.trim()),
            ),
          ),
          Expanded(
            child: _query.length >= 2
                ? Loader<Map<String, dynamic>>(
                    key: ValueKey('search-$_query'),
                    load: () async => Map<String, dynamic>.from((await api.get('/search', query: {'q': _query}))['data'] as Map),
                    builder: (context, d, _) {
                      final users = _list(d['users'], UserSummary.fromJson);
                      final videos = _list(d['videos'], Video.fromJson);
                      final unis = _list(d['universities'], University.fromJson);
                      final tags = ((d['hashtags'] as List?) ?? const []).map((e) => '${(e as Map)['tag']}').toList();
                      if (users.isEmpty && videos.isEmpty && unis.isEmpty && tags.isEmpty) {
                        return Center(child: Text('No results for “$_query”.', style: const TextStyle(color: Brand.muted)));
                      }
                      return ListView(padding: const EdgeInsets.symmetric(horizontal: 16), children: [
                        if (users.isNotEmpty) ...[const SectionTitle('Creators'), for (final u in users.take(6)) UserTile(user: u)],
                        if (unis.isNotEmpty) ...[
                          const SectionTitle('Campuses'),
                          Wrap(spacing: 8, runSpacing: 8, children: [
                            for (final u in unis) ActionChip(label: Text('🎓 ${u.name}'), onPressed: () => context.push('/campus/${u.slug}')),
                          ]),
                        ],
                        if (tags.isNotEmpty) ...[
                          const SectionTitle('Hashtags'),
                          Wrap(spacing: 8, runSpacing: 8, children: [for (final t in tags) ActionChip(label: Text('#$t'), onPressed: () => context.push('/tag/$t'))]),
                        ],
                        if (videos.isNotEmpty) ...[const SectionTitle('Videos'), VideoGrid(videos: videos)],
                        const SizedBox(height: 24),
                      ]);
                    },
                  )
                : Loader<Map<String, dynamic>>(
                    load: () async => Map<String, dynamic>.from((await api.get('/discover'))['data'] as Map),
                    builder: (context, d, reload) {
                      final challenges = _list(d['challenges'], Challenge.fromJson);
                      final tags = ((d['trending_hashtags'] as List?) ?? const []).map((e) => '${(e as Map)['tag']}').toList();
                      final campus = _list(d['on_your_campus'], Video.fromJson);
                      return RefreshIndicator(
                        onRefresh: reload,
                        child: ListView(padding: const EdgeInsets.symmetric(horizontal: 16), children: [
                          const SectionTitle('Trending now'),
                          VideoGrid(videos: _list(d['trending'], Video.fromJson)),
                          if (campus.isNotEmpty) ...[const SectionTitle('Popular on your campus'), VideoGrid(videos: campus)],
                          if (tags.isNotEmpty) ...[
                            const SectionTitle('Trending hashtags'),
                            Wrap(spacing: 8, runSpacing: 8, children: [for (final t in tags) ActionChip(label: Text('#$t'), onPressed: () => context.push('/tag/$t'))]),
                          ],
                          if (challenges.isNotEmpty) ...[
                            const SectionTitle('Trending challenges'),
                            for (final c in challenges) ChallengeCard(challenge: c),
                          ],
                          const SectionTitle('New creators'),
                          CreatorChips(users: _list(d['new_creators'], UserSummary.fromJson)),
                          const SectionTitle('Campus Radar'),
                          ListTile(
                            contentPadding: EdgeInsets.zero,
                            leading: const Icon(Icons.event, color: Brand.lime),
                            title: const Text('Upcoming events across campuses'),
                            trailing: const Icon(Icons.chevron_right),
                            onTap: () => context.push('/events'),
                          ),
                          const SizedBox(height: 24),
                        ]),
                      );
                    },
                  ),
          ),
        ]),
      ),
    );
  }
}

class ChallengeCard extends StatelessWidget {
  const ChallengeCard({super.key, required this.challenge});
  final Challenge challenge;
  @override
  Widget build(BuildContext context) {
    final left = challenge.endsAt.difference(DateTime.now());
    final when = left.isNegative ? 'ended' : (left.inDays >= 1 ? '${left.inDays}d left' : '${left.inHours}h left');
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      child: ListTile(
        title: Text(challenge.title, style: const TextStyle(fontWeight: FontWeight.w800)),
        subtitle: Text('#${challenge.hashtag} · ${challenge.entries} entries · $when'),
        trailing: const Icon(Icons.emoji_events_outlined, color: Brand.lime),
        onTap: () => context.push('/challenge/${challenge.slug}'),
      ),
    );
  }
}

class TagScreen extends StatelessWidget {
  const TagScreen({super.key, required this.tag});
  final String tag;
  @override
  Widget build(BuildContext context) {
    final api = context.read<Session>().api;
    return Scaffold(
      appBar: AppBar(title: Text('#$tag')),
      body: Loader<Paged<Video>>(
        load: () => api.videos('/hashtags/${Uri.encodeComponent(tag)}'),
        builder: (context, page, _) => ListView(padding: const EdgeInsets.all(12), children: [VideoGrid(videos: page.items)]),
      ),
    );
  }
}
