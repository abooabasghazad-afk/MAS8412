export interface User {
  id: number;
  username: str;
  account_name: string;
  age: number | null;
  job: string;
  role: 'user' | 'admin';
  is_active: boolean;
  timezone: string;
  calendar: 'jalali' | 'gregorian';
  preferred_language: 'fa' | 'en' | 'ar';
  theme: 'light' | 'dark' | 'system';
  notifications_enabled: boolean;
  room_defaults: RoomDefaults;
  storage_used_bytes: number;
  created_at_ms: number;
  has_recovery_code: boolean;
}

export interface RoomDefaults {
  capacity?: number;
  global_seconds?: number;
  timing_mode?: 'global' | 'individual';
  order_mode?: 'manual' | 'alpha' | 'age';
  room_mode?: RoomMode;
  public_enabled?: boolean;
  recording_enabled?: boolean;
  live_files_enabled?: boolean;
}

export type RoomMode = 'debate' | 'election' | 'presentation' | 'class' | 'brainstorming' | 'custom';

export interface ModeConfig {
  timer_enabled?: boolean;
  rebuttal_enabled?: boolean;
  rebuttal_seconds?: number;
  teams?: string[];
  voting_enabled?: boolean;
  questions_enabled?: boolean;
  attendance_enabled?: boolean;
  screen_share?: boolean;
}

export type str = string;

export interface Speaker {
  id: number;
  room_id: number;
  order_index: number;
  name: string;
  gender: string;
  age: number | null;
  description: string;
  speaking_seconds: number;
  team?: string;
  is_candidate?: boolean;
  is_finished: boolean;
  finished_at_ms: number;
  elapsed_ms: number;
  overtime_ms: number;
}

export interface OwnerSpeaker extends Speaker {
  speaker_code: string | null;
  presence_status: 'offline' | 'connected' | 'ready';
  presence_last_seen_at_ms: number;
}

export interface SpeechFile {
  id: number;
  room_id: number;
  speaker_id: number | null;
  filename: string;
  content_type: string;
  size_bytes: number;
  upload_type: 'common' | 'speaker' | 'recording';
  approval_status: 'pending' | 'approved' | 'rejected';
  duration_ms: number | null;
  speaker_name: string;
  created_at_ms: number;
}

export interface RoomSummary {
  id: number;
  name: string;
  description: string;
  capacity: number;
  recording_enabled: boolean;
  live_files_enabled: boolean;
  speaker_mode_enabled: boolean;
  speaker_uploads_enabled: boolean;
  public_enabled: boolean;
  timing_mode: 'global' | 'individual';
  global_seconds: number;
  order_mode: 'manual' | 'alpha' | 'age';
  room_mode: RoomMode;
  custom_mode_label: string;
  mode_config: ModeConfig;
  screen_share_enabled: boolean;
  storage_used_bytes: number;
  created_at_ms: number;
  speaker_count: number;
  active_speaker_count: number;
}

export interface RoomDetail extends RoomSummary {
  public_token: string | null;
  speakers: OwnerSpeaker[];
  files: SpeechFile[];
  recordings: SpeechFile[];
}

export interface TimerState {
  room_id: number;
  version: number;
  running: boolean;
  awaiting_decision: boolean;
  stop_reason: string;
  current_index: number;
  current_speaker_id: number | null;
  current_speaker: Speaker | null;
  elapsed_ms: number;
  remaining_ms: number;
  overtime_ms: number;
  limit_ms: number;
  total_speakers: number;
  finished_speakers: number;
  speakers: Speaker[];
  live_files: SpeechFile[];
  recording_status: 'inactive' | 'recording' | 'paused' | 'saving';
  room_mode: RoomMode;
  custom_mode_label: string;
  mode_config: ModeConfig;
  screen_share_enabled: boolean;
}

export interface PublicRoomState {
  room_name: string;
  public_enabled: boolean;
  speaker_mode_enabled: boolean;
  speaker_uploads_enabled: boolean;
  running: boolean;
  awaiting_decision: boolean;
  current_index: number;
  current_speaker: Speaker | null;
  elapsed_ms: number;
  remaining_ms: number;
  overtime_ms: number;
  limit_ms: number;
  total_speakers: number;
  finished_speakers: number;
  speakers: Speaker[];
  live_files: SpeechFile[];
  room_mode: RoomMode;
  custom_mode_label: string;
  mode_config: ModeConfig;
  screen_share_enabled: boolean;
}

export interface AdminStats {
  users_count: number;
  rooms_count: number;
  recordings_count: number;
  total_storage_bytes: number;
  active_users_24h?: number;
  active_rooms?: number;
  total_speakers?: number;
  files_count?: number;
  open_tickets?: number;
  storage_quota_bytes?: number;
}

export interface AdminUser {
  id: number;
  username: string;
  account_name: string;
  job?: string;
  age?: number | null;
  role: string;
  is_active: boolean;
  rooms_count: number;
  storage_used_bytes: number;
  created_at_ms: number;
  last_login_at_ms: number;
}

export interface AdminRoom {
  id: number;
  owner_id: number;
  owner_username: string;
  name: string;
  capacity: number;
  speakers_count: number;
  storage_used_bytes: number;
  room_mode?: RoomMode;
  public_enabled?: boolean;
  created_at_ms: number;
}

export interface SupportMessage {
  id: number;
  sender_id: number | null;
  sender_role: 'user' | 'admin';
  sender_username?: string;
  message: string;
  created_at_ms: number;
}

export interface SupportTicket {
  id: number;
  user_id: number;
  username?: string;
  subject: string;
  status: 'open' | 'answered' | 'closed';
  created_at_ms: number;
  updated_at_ms: number;
  last_message_at_ms: number;
  messages?: SupportMessage[];
}

export interface SiteSettings {
  registration_enabled: boolean;
  support_enabled: boolean;
  max_rooms_per_user: number;
  min_room_capacity: number;
  max_room_capacity: number;
  max_upload_mb: number;
  max_room_storage_mb: number;
  max_user_storage_mb: number;
  max_room_name_length: number;
  max_description_length: number;
  max_recording_minutes: number;
  api_max_per_minute: number;
  default_language: 'fa' | 'en' | 'ar';
}

export interface VoteResults {
  voting_enabled: boolean;
  total_votes: number;
  candidates: { speaker_id: number; name: string; team: string; votes: number }[];
  my_vote: number | null;
}

export interface RoomQuestion {
  id: number;
  author_name: string;
  text: string;
  status: 'pending' | 'answered' | 'closed';
  created_at_ms: number;
}

export interface AttendanceSummary {
  attendance_enabled: boolean;
  active_count: number;
  total_count: number;
  attendees: { viewer_key: string; display_name: string; first_seen_ms: number; last_seen_ms: number; active: boolean }[];
}

export interface AuditLog {
  id: number;
  actor_username: string;
  action: string;
  severity: string;
  target_type: string;
  target_id: string;
  detail: string;
  ip: string;
  created_at_ms: number;
}
