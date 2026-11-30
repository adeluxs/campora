export type UserSummary = {
  id: string;
  username: string;
  name: string;
  avatar_url: string | null;
  is_verified_student: boolean;
  is_verified_creator: boolean;
  account_type: "viewer" | "creator" | "business";
  university?: { id: string; short_name: string; slug: string };
};

export type Profile = UserSummary & {
  bio: string | null;
  website: string | null;
  is_private: boolean;
  stats: { followers: number; following: number; likes: number; videos: number };
  viewer: { is_self: boolean; following: boolean; blocked: boolean } | null;
};

export type Me = Profile & {
  email: string | null;
  email_verified: boolean;
  can_publish: boolean;
  roles: string[];
  permissions: string[];
};

export type Video = {
  id: string;
  caption: string | null;
  creator: UserSummary;
  university: { id: string; name: string; short_name: string; slug: string } | null;
  category: { slug: string; name: string } | null;
  hashtags: string[];
  sound: { title: string; attribution: string | null } | null;
  playback: {
    hls_url: string | null;
    thumbnail_url: string | null;
    duration_seconds: number | null;
    width: number | null;
    height: number | null;
  };
  is_sponsored: boolean;
  stats: { views: number; likes: number; comments: number; shares: number; bookmarks: number };
  viewer: { liked: boolean; bookmarked: boolean; following: boolean } | null;
  share_url: string;
  published_at: string | null;
};

export type University = {
  id: string;
  name: string;
  short_name: string;
  slug: string;
  type: string;
  state: string | null;
  city: string | null;
  hashtag: string | null;
  logo_url: string | null;
  stats?: { verified_students: number; videos: number | null };
};

export type CampusEvent = {
  id: string;
  title: string;
  description: string | null;
  category: string;
  venue: string | null;
  starts_at: string;
  ends_at: string | null;
  university: { slug: string; short_name: string } | null;
};

export type Challenge = {
  id: string;
  slug: string;
  title: string;
  description: string;
  rules: string | null;
  type: string;
  hashtag: string;
  students_only: boolean;
  sponsor_name: string | null;
  prize_description: string | null;
  starts_at: string;
  ends_at: string;
  status: string;
  is_open: boolean;
  entries_count: number | null;
};

export type Comment = {
  id: string;
  body: string | null;
  status: string;
  author: UserSummary;
  replies_count: number;
  created_at: string;
};

export type ApiEnvelope<T> = {
  success: boolean;
  data: T;
  meta?: { next_cursor?: string | null; [k: string]: unknown };
  error?: { code: string; message: string; fields?: Record<string, string[]> };
};
