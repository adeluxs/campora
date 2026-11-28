import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import 'screens/auth_screens.dart';
import 'screens/campus_screens.dart';
import 'screens/create_screen.dart';
import 'screens/discover_screen.dart';
import 'screens/feed_screen.dart';
import 'screens/misc_screens.dart';
import 'screens/profile_screen.dart';
import 'screens/shell.dart';
import 'screens/verify_screen.dart';
import 'state/session.dart';

/// Routes that need a signed-in user; others are browsable anonymously.
const _authRequired = ['/create', '/verify', '/notifications', '/studio', '/settings', '/me'];

GoRouter buildRouter(Session session) => GoRouter(
      initialLocation: '/',
      refreshListenable: session,
      redirect: (context, state) {
        final loc = state.matchedLocation;
        if (!session.signedIn && _authRequired.any((p) => loc == p || loc.startsWith('$p/'))) {
          return '/login?next=${Uri.encodeComponent(state.uri.toString())}';
        }
        if (session.signedIn && (loc == '/login' || loc == '/signup')) {
          return state.uri.queryParameters['next'] ?? '/';
        }
        return null;
      },
      routes: [
        StatefulShellRoute.indexedStack(
          builder: (context, state, shell) => AppShell(shell: shell),
          branches: [
            StatefulShellBranch(routes: [GoRoute(path: '/', builder: (_, __) => const FeedScreen())]),
            StatefulShellBranch(routes: [GoRoute(path: '/discover', builder: (_, __) => const DiscoverScreen())]),
            StatefulShellBranch(routes: [GoRoute(path: '/create', builder: (_, __) => const CreateScreen())]),
            StatefulShellBranch(routes: [GoRoute(path: '/campus', builder: (_, __) => const CampusListScreen())]),
            StatefulShellBranch(routes: [GoRoute(path: '/me', builder: (_, __) => const MyProfileScreen())]),
          ],
        ),
        GoRoute(path: '/login', builder: (_, s) => LoginScreen(next: s.uri.queryParameters['next'])),
        GoRoute(path: '/signup', builder: (_, __) => const SignupScreen()),
        GoRoute(path: '/verify', builder: (_, __) => const VerifyScreen()),
        GoRoute(path: '/video/:id', builder: (_, s) => VideoScreen(id: s.pathParameters['id']!)),
        GoRoute(path: '/u/:username', builder: (_, s) => ProfileScreen(username: s.pathParameters['username']!)),
        GoRoute(path: '/campus/:slug', builder: (_, s) => CampusScreen(slug: s.pathParameters['slug']!)),
        GoRoute(path: '/tag/:tag', builder: (_, s) => TagScreen(tag: s.pathParameters['tag']!)),
        GoRoute(path: '/challenge/:slug', builder: (_, s) => ChallengeScreen(slug: s.pathParameters['slug']!)),
        GoRoute(path: '/events', builder: (_, __) => const EventsScreen()),
        GoRoute(path: '/notifications', builder: (_, __) => const NotificationsScreen()),
        GoRoute(path: '/studio', builder: (_, __) => const StudioScreen()),
        GoRoute(path: '/settings', builder: (_, __) => const SettingsScreen()),
      ],
      errorBuilder: (context, state) => Scaffold(
        appBar: AppBar(),
        body: const Center(child: Text('This page went to lectures.')),
      ),
    );
