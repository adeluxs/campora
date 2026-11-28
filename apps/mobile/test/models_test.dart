import 'package:campora/api/models.dart';
import 'package:campora/widgets/common.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('parses a video resource from the API', () {
    final v = Video.fromJson({
      'id': 'v1',
      'caption': 'Hello #campus',
      'creator': {
        'id': 'u1', 'username': 'ada', 'name': 'Ada Obi', 'is_verified_student': true,
        'university': {'id': 'x', 'short_name': 'UNILAG', 'slug': 'unilag'},
      },
      'university': {'id': 'x', 'name': 'University of Lagos', 'short_name': 'UNILAG', 'slug': 'unilag'},
      'hashtags': ['campus'],
      'playback': {'hls_url': 'https://example.com/v.m3u8', 'duration_seconds': 30.5},
      'stats': {'views': 1200, 'likes': 30, 'comments': 2, 'shares': 1, 'bookmarks': 0},
      'viewer': {'liked': true, 'bookmarked': false, 'following': false},
      'share_url': 'https://campora.app/v/v1',
    });
    expect(v.creator.isVerifiedStudent, isTrue);
    expect(v.creator.university?.shortName, 'UNILAG');
    expect(v.durationSeconds, 30.5);
    expect(v.liked, isTrue);
    expect(v.stats.views, 1200);
  });

  test('parses /auth/me including permissions', () {
    final me = Me.fromJson({
      'id': 'u1', 'username': 'ada', 'name': 'Ada', 'email_verified': true, 'can_publish': false,
      'stats': {'followers': 3, 'following': 1, 'likes': 9, 'videos': 0},
      'permissions': ['admin.access'],
    });
    expect(me.emailVerified, isTrue);
    expect(me.permissions, contains('admin.access'));
    expect(me.profile.stats.followers, 3);
  });

  test('compact number formatting', () {
    expect(compact(999), '999');
    expect(compact(1500), '1.5K');
    expect(compact(25000), '25K');
    expect(compact(3400000), '3.4M');
  });
}
