// Plain data classes mirroring the API resources (see docs/API.md).

int _int(dynamic v) => v is int ? v : (v is num ? v.toInt() : int.tryParse('$v') ?? 0);
double? _double(dynamic v) => v == null ? null : (v is num ? v.toDouble() : double.tryParse('$v'));
Map<String, dynamic> _map(dynamic v) => v is Map ? Map<String, dynamic>.from(v) : <String, dynamic>{};

class UniversityRef {
  UniversityRef({required this.id, required this.shortName, required this.slug, this.name});
  final String id;
  final String shortName;
  final String slug;
  final String? name;

  static UniversityRef? maybe(dynamic j) {
    if (j is! Map) return null;
    final m = _map(j);
    return UniversityRef(id: '${m['id']}', shortName: '${m['short_name'] ?? ''}', slug: '${m['slug'] ?? ''}', name: m['name'] as String?);
  }
}

class UserSummary {
  UserSummary({
    required this.id,
    required this.username,
    required this.name,
    this.avatarUrl,
    this.isVerifiedStudent = false,
    this.isVerifiedCreator = false,
    this.accountType = 'viewer',
    this.university,
  });

  final String id;
  final String username;
  final String name;
  final String? avatarUrl;
  final bool isVerifiedStudent;
  final bool isVerifiedCreator;
  final String accountType;
  final UniversityRef? university;

  factory UserSummary.fromJson(Map<String, dynamic> j) => UserSummary(
        id: '${j['id']}',
        username: '${j['username']}',
        name: '${j['name'] ?? ''}',
        avatarUrl: j['avatar_url'] as String?,
        isVerifiedStudent: j['is_verified_student'] == true,
        isVerifiedCreator: j['is_verified_creator'] == true,
        accountType: '${j['account_type'] ?? 'viewer'}',
        university: UniversityRef.maybe(j['university']),
      );
}

class ProfileStats {
  ProfileStats(this.followers, this.following, this.likes, this.videos);
  final int followers, following, likes, videos;
  factory ProfileStats.fromJson(Map<String, dynamic> j) =>
      ProfileStats(_int(j['followers']), _int(j['following']), _int(j['likes']), _int(j['videos']));
}

class Profile {
  Profile({required this.user, this.bio, this.isPrivate = false, required this.stats, this.isSelf = false, this.following = false});
  final UserSummary user;
  final String? bio;
  final bool isPrivate;
  final ProfileStats stats;
  final bool isSelf;
  final bool following;

  factory Profile.fromJson(Map<String, dynamic> j) {
    final viewer = _map(j['viewer']);
    return Profile(
      user: UserSummary.fromJson(j),
      bio: j['bio'] as String?,
      isPrivate: j['is_private'] == true,
      stats: ProfileStats.fromJson(_map(j['stats'])),
      isSelf: viewer['is_self'] == true,
      following: viewer['following'] == true,
    );
  }
}

class Me {
  Me({
    required this.profile,
    this.email,
    this.emailVerified = false,
    this.canPublish = false,
    this.permissions = const [],
    this.settings = const {},
    this.status = 'active',
  });
  final Profile profile;
  final String? email;
  final bool emailVerified;
  final bool canPublish;
  final List<String> permissions;
  final Map<String, dynamic> settings;
  final String status;

  UserSummary get user => profile.user;

  factory Me.fromJson(Map<String, dynamic> j) => Me(
        profile: Profile.fromJson(j),
        email: j['email'] as String?,
        emailVerified: j['email_verified'] == true,
        canPublish: j['can_publish'] == true,
        permissions: ((j['permissions'] as List?) ?? const []).map((e) => '$e').toList(),
        settings: _map(j['settings']),
        status: '${j['status'] ?? 'active'}',
      );
}

class VideoStats {
  VideoStats({this.views = 0, this.likes = 0, this.comments = 0, this.shares = 0, this.bookmarks = 0});
  int views, likes, comments, shares, bookmarks;
  factory VideoStats.fromJson(Map<String, dynamic> j) => VideoStats(
        views: _int(j['views']),
        likes: _int(j['likes']),
        comments: _int(j['comments']),
        shares: _int(j['shares']),
        bookmarks: _int(j['bookmarks']),
      );
}

class Video {
  Video({
    required this.id,
    this.caption,
    required this.creator,
    this.university,
    this.categoryName,
    this.hashtags = const [],
    this.soundTitle,
    this.hlsUrl,
    this.thumbnailUrl,
    this.durationSeconds,
    this.isSponsored = false,
    required this.stats,
    this.liked = false,
    this.bookmarked = false,
    this.followingCreator = false,
    required this.shareUrl,
    this.status,
    this.moderationStatus,
    this.failureReason,
  });

  final String id;
  final String? caption;
  final UserSummary creator;
  final UniversityRef? university;
  final String? categoryName;
  final List<String> hashtags;
  final String? soundTitle;
  final String? hlsUrl;
  final String? thumbnailUrl;
  final double? durationSeconds;
  final bool isSponsored;
  final VideoStats stats;
  bool liked;
  bool bookmarked;
  bool followingCreator;
  final String shareUrl;
  final String? status;
  final String? moderationStatus;
  final String? failureReason;

  factory Video.fromJson(Map<String, dynamic> j) {
    final playback = _map(j['playback']);
    final viewer = _map(j['viewer']);
    return Video(
      id: '${j['id']}',
      caption: j['caption'] as String?,
      creator: UserSummary.fromJson(_map(j['creator'])),
      university: UniversityRef.maybe(j['university']),
      categoryName: _map(j['category'])['name'] as String?,
      hashtags: ((j['hashtags'] as List?) ?? const []).map((e) => '$e').toList(),
      soundTitle: _map(j['sound'])['title'] as String?,
      hlsUrl: playback['hls_url'] as String?,
      thumbnailUrl: playback['thumbnail_url'] as String?,
      durationSeconds: _double(playback['duration_seconds']),
      isSponsored: j['is_sponsored'] == true,
      stats: VideoStats.fromJson(_map(j['stats'])),
      liked: viewer['liked'] == true,
      bookmarked: viewer['bookmarked'] == true,
      followingCreator: viewer['following'] == true,
      shareUrl: '${j['share_url'] ?? ''}',
      status: j['status'] as String?,
      moderationStatus: j['moderation_status'] as String?,
      failureReason: j['failure_reason'] as String?,
    );
  }
}

class University {
  University({required this.id, required this.name, required this.shortName, required this.slug, this.type = 'university', this.state, this.city, this.hashtag, this.verifiedStudents, this.videos});
  final String id, name, shortName, slug, type;
  final String? state, city, hashtag;
  final int? verifiedStudents, videos;

  factory University.fromJson(Map<String, dynamic> j) {
    final stats = _map(j['stats']);
    return University(
      id: '${j['id']}',
      name: '${j['name']}',
      shortName: '${j['short_name']}',
      slug: '${j['slug']}',
      type: '${j['type'] ?? 'university'}',
      state: j['state'] as String?,
      city: j['city'] as String?,
      hashtag: j['hashtag'] as String?,
      verifiedStudents: stats.isEmpty ? null : _int(stats['verified_students']),
      videos: stats.isEmpty ? null : _int(stats['videos']),
    );
  }
}

class CampusEvent {
  CampusEvent({required this.id, required this.title, this.description, required this.category, this.venue, required this.startsAt, this.university});
  final String id, title, category;
  final String? description, venue;
  final DateTime startsAt;
  final UniversityRef? university;

  factory CampusEvent.fromJson(Map<String, dynamic> j) => CampusEvent(
        id: '${j['id']}',
        title: '${j['title']}',
        description: j['description'] as String?,
        category: '${j['category'] ?? 'other'}',
        venue: j['venue'] as String?,
        startsAt: DateTime.tryParse('${j['starts_at']}')?.toLocal() ?? DateTime.now(),
        university: UniversityRef.maybe(j['university']),
      );
}

class Challenge {
  Challenge({required this.slug, required this.title, required this.description, required this.hashtag, required this.type, required this.endsAt, this.isOpen = false, this.studentsOnly = true, this.prize, this.rules, this.entries = 0});
  final String slug, title, description, hashtag, type;
  final DateTime endsAt;
  final bool isOpen, studentsOnly;
  final String? prize, rules;
  final int entries;

  factory Challenge.fromJson(Map<String, dynamic> j) => Challenge(
        slug: '${j['slug']}',
        title: '${j['title']}',
        description: '${j['description'] ?? ''}',
        hashtag: '${j['hashtag']}',
        type: '${j['type']}',
        endsAt: DateTime.tryParse('${j['ends_at']}')?.toLocal() ?? DateTime.now(),
        isOpen: j['is_open'] == true,
        studentsOnly: j['students_only'] != false,
        prize: j['prize_description'] as String?,
        rules: j['rules'] as String?,
        entries: _int(j['entries_count']),
      );
}

class Comment {
  Comment({required this.id, this.body, required this.author, this.repliesCount = 0, required this.createdAt});
  final String id;
  final String? body;
  final UserSummary author;
  final int repliesCount;
  final DateTime createdAt;

  factory Comment.fromJson(Map<String, dynamic> j) => Comment(
        id: '${j['id']}',
        body: j['body'] as String?,
        author: UserSummary.fromJson(_map(j['author'])),
        repliesCount: _int(j['replies_count']),
        createdAt: DateTime.tryParse('${j['created_at']}')?.toLocal() ?? DateTime.now(),
      );
}

class AppNotification {
  AppNotification({required this.id, required this.kind, required this.data, required this.read, required this.createdAt});
  final String id, kind;
  final Map<String, dynamic> data;
  final bool read;
  final DateTime createdAt;

  factory AppNotification.fromJson(Map<String, dynamic> j) => AppNotification(
        id: '${j['id']}',
        kind: '${j['kind']}',
        data: _map(j['data']),
        read: j['read'] == true,
        createdAt: DateTime.tryParse('${j['created_at']}')?.toLocal() ?? DateTime.now(),
      );
}

class Verification {
  Verification({required this.id, required this.status, required this.method, this.reason, this.universityName});
  final String id, status, method;
  final String? reason, universityName;

  factory Verification.fromJson(Map<String, dynamic> j) => Verification(
        id: '${j['id']}',
        status: '${j['status']}',
        method: '${j['method']}',
        reason: j['decision_reason'] as String?,
        universityName: _map(j['university'])['name'] as String?,
      );
}

/// A page of cursor-paginated results.
class Paged<T> {
  Paged(this.items, this.nextCursor);
  final List<T> items;
  final String? nextCursor;
}
