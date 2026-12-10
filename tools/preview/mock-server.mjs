// سرور پیش‌نمایش محلی: بیلد فرانت‌اند (frontend/dist) + API نمونه، بدون PHP/MySQL.
// اجرا:  node tools/preview/mock-server.mjs       →  http://127.0.0.1:3000
// فقط برای دیدن ظاهر و جریان UI است؛ داده‌ها در حافظه و موقتی‌اند.
import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const DIST = path.join(ROOT, 'frontend/dist');
const PORT = Number(process.env.PORT || 3000);
const now = Date.now();

const modeConfigs = {
  debate: { timer_enabled: true, rebuttal_enabled: true, rebuttal_seconds: 120, teams: ['موافق', 'مخالف'], voting_enabled: false, questions_enabled: false, attendance_enabled: false, screen_share: false },
  election: { timer_enabled: true, rebuttal_enabled: false, rebuttal_seconds: 0, teams: [], voting_enabled: true, questions_enabled: true, attendance_enabled: false, screen_share: false },
  presentation: { timer_enabled: true, rebuttal_enabled: false, rebuttal_seconds: 0, teams: [], voting_enabled: false, questions_enabled: true, attendance_enabled: false, screen_share: true },
  class: { timer_enabled: true, rebuttal_enabled: false, rebuttal_seconds: 0, teams: [], voting_enabled: false, questions_enabled: true, attendance_enabled: true, screen_share: false },
  brainstorming: { timer_enabled: false, rebuttal_enabled: false, rebuttal_seconds: 0, teams: [], voting_enabled: false, questions_enabled: true, attendance_enabled: false, screen_share: false },
  custom: { timer_enabled: true, rebuttal_enabled: false, rebuttal_seconds: 0, teams: [], voting_enabled: false, questions_enabled: false, attendance_enabled: false, screen_share: false },
};

const me = {
  id: 1, username: 'admin', account_name: 'مدیر سامانه', age: 32, job: 'مدیر رویداد', role: 'admin',
  is_active: true, timezone: 'Asia/Tehran', calendar: 'jalali', preferred_language: 'fa', theme: 'dark',
  notifications_enabled: true,
  room_defaults: { capacity: 12, global_seconds: 600, timing_mode: 'global', order_mode: 'manual', room_mode: 'debate', public_enabled: true, recording_enabled: true },
  storage_used_bytes: 73400320, created_at_ms: now - 86400000 * 40, has_recovery_code: true,
};

const rooms = [
  { id: 101, name: 'مناظرهٔ دانشجویی — دور دوم', room_mode: 'debate', capacity: 40, global_seconds: 300, public_token: 'demo-debate', speaker_count: 4 },
  { id: 102, name: 'انتخابات شورای صنفی', room_mode: 'election', capacity: 80, global_seconds: 240, public_token: 'demo-election', speaker_count: 3 },
  { id: 103, name: 'ارائهٔ محصول نسخهٔ ۲', room_mode: 'presentation', capacity: 60, global_seconds: 900, public_token: 'demo-present', speaker_count: 2 },
  { id: 104, name: 'کلاس تحلیل داده', room_mode: 'class', capacity: 50, global_seconds: 600, public_token: 'demo-class', speaker_count: 3 },
  { id: 105, name: 'طوفان فکری تیم طراحی', room_mode: 'brainstorming', capacity: 20, global_seconds: 0, public_token: 'demo-brain', speaker_count: 5 },
];

const names = ['سارا احمدی', 'محمد رضایی', 'نگار کریمی', 'علی موسوی', 'لیلا حسینی', 'امید صادقی'];

function speakersOf(room) {
  const teams = modeConfigs[room.room_mode].teams || [];
  return Array.from({ length: room.speaker_count }).map((_, i) => ({
    id: room.id * 10 + i, room_id: room.id, order_index: i, name: names[i % names.length],
    gender: i % 2 ? 'male' : 'female', age: 24 + i, description: 'سخنران نمونهٔ پیش‌نمایش',
    speaking_seconds: room.global_seconds || 300, team: teams.length ? teams[i % teams.length] : '',
    is_candidate: room.room_mode === 'election', is_finished: i === 0, finished_at_ms: i === 0 ? now - 600000 : 0,
    elapsed_ms: i === 0 ? 120000 : 0, overtime_ms: 0, speaker_code: 'AB' + (10 + i) + 'X',
    presence_status: i === 1 ? 'ready' : i === 2 ? 'connected' : 'offline', presence_last_seen_at_ms: now - 5000,
  }));
}

const summary = (r) => ({
  id: r.id, name: r.name, description: 'اتاق نمونه برای پیش‌نمایش', capacity: r.capacity,
  recording_enabled: true, live_files_enabled: true, speaker_mode_enabled: true, speaker_uploads_enabled: true,
  public_enabled: true, timing_mode: 'global', global_seconds: r.global_seconds, order_mode: 'manual',
  room_mode: r.room_mode, custom_mode_label: '', mode_config: modeConfigs[r.room_mode],
  screen_share_enabled: r.room_mode === 'presentation', storage_used_bytes: 5242880,
  created_at_ms: now - 86400000, speaker_count: r.speaker_count, active_speaker_count: 1,
});

const files = [
  { id: 9001, room_id: 101, speaker_id: null, filename: 'مقدمهٔ رویداد.mp3', content_type: 'audio/mpeg', size_bytes: 1048576, upload_type: 'common', approval_status: 'approved', duration_ms: 42000, speaker_name: '', created_at_ms: now - 7200000 },
  { id: 9002, room_id: 101, speaker_id: null, filename: 'اسلایدهای تیم موافق.pdf', content_type: 'application/pdf', size_bytes: 524288, upload_type: 'speaker', approval_status: 'pending', duration_ms: null, speaker_name: 'سارا احمدی', created_at_ms: now - 3600000 },
];

const detail = (r) => ({ ...summary(r), public_token: r.public_token, speakers: speakersOf(r), files: files.filter((f) => f.room_id === r.id), recordings: [] });

function timerState(r) {
  const sp = speakersOf(r);
  const limit = (r.global_seconds || 300) * 1000;
  return {
    room_id: r.id, version: 3, running: r.id === 103, awaiting_decision: false, stop_reason: '',
    current_index: 1, current_speaker_id: sp[1].id, current_speaker: sp[1], elapsed_ms: 84000,
    remaining_ms: limit - 84000, overtime_ms: 0, limit_ms: limit, total_speakers: sp.length,
    finished_speakers: 1, speakers: sp, live_files: files.filter((f) => f.room_id === r.id),
    recording_status: 'inactive', room_mode: r.room_mode, custom_mode_label: '',
    mode_config: modeConfigs[r.room_mode], screen_share_enabled: r.room_mode === 'presentation',
  };
}

const publicState = (r) => {
  const t = timerState(r);
  return {
    room_name: r.name, public_enabled: true, speaker_mode_enabled: true, speaker_uploads_enabled: true,
    running: t.running, awaiting_decision: false, current_index: t.current_index, current_speaker: t.current_speaker,
    elapsed_ms: t.elapsed_ms, remaining_ms: t.remaining_ms, overtime_ms: 0, limit_ms: t.limit_ms,
    total_speakers: t.total_speakers, finished_speakers: t.finished_speakers, speakers: t.speakers,
    live_files: t.live_files, room_mode: t.room_mode, custom_mode_label: '',
    mode_config: modeConfigs[r.room_mode], screen_share_enabled: t.screen_share_enabled,
  };
};

const users = [
  { id: 1, username: 'admin', account_name: 'مدیر سامانه', job: 'مدیر رویداد', age: 32, role: 'admin', is_active: true, rooms_count: 5, storage_used_bytes: 73400320, created_at_ms: now - 86400000 * 40, last_login_at_ms: now - 600000 },
  { id: 2, username: 'sara', account_name: 'سارا احمدی', job: 'دانشجو', age: 24, role: 'user', is_active: true, rooms_count: 2, storage_used_bytes: 10485760, created_at_ms: now - 86400000 * 12, last_login_at_ms: now - 3600000 },
  { id: 3, username: 'reza', account_name: 'محمد رضایی', job: 'دبیر', age: 38, role: 'user', is_active: false, rooms_count: 0, storage_used_bytes: 0, created_at_ms: now - 86400000 * 9, last_login_at_ms: now - 86400000 * 6 },
];

const tickets = [
  { id: 501, user_id: 2, username: 'sara', subject: 'اشتراک صفحه روی موبایل کار نمی‌کند', status: 'open', created_at_ms: now - 7200000, updated_at_ms: now - 3600000, last_message_at_ms: now - 3600000, messages: [
    { id: 1, sender_id: 2, sender_role: 'user', sender_username: 'sara', message: 'در اتاق ارائه، دکمهٔ اشتراک صفحه را می‌زنم ولی تصویر نمی‌آید.', created_at_ms: now - 7200000 },
    { id: 2, sender_id: 1, sender_role: 'admin', sender_username: 'admin', message: 'سلام، لطفاً از HTTPS استفاده کنید و مجوز ضبط صفحه را بدهید.', created_at_ms: now - 3600000 },
  ] },
  { id: 502, user_id: 3, username: 'reza', subject: 'درخواست افزایش فضای ذخیره‌سازی', status: 'closed', created_at_ms: now - 86400000 * 2, updated_at_ms: now - 86400000, last_message_at_ms: now - 86400000, messages: [] },
];

const siteSettings = {
  registration_enabled: true, support_enabled: true, max_rooms_per_user: 10, min_room_capacity: 1, max_room_capacity: 100,
  max_upload_mb: 50, max_room_storage_mb: 500, max_user_storage_mb: 2000, max_room_name_length: 120,
  max_description_length: 2000, max_recording_minutes: 180, api_max_per_minute: 600, default_language: 'fa',
};

const questions = [
  { id: 1, author_name: 'تماشاگر ۱', text: 'زمان پاسخ به پرسش‌ها چقدر است؟', status: 'pending', created_at_ms: now - 600000 },
  { id: 2, author_name: 'تماشاگر ۲', text: 'آیا فایل ارائه در دسترس خواهد بود؟', status: 'answered', created_at_ms: now - 900000 },
];

const attendance = {
  attendance_enabled: true, active_count: 12, total_count: 27,
  attendees: Array.from({ length: 6 }).map((_, i) => ({ viewer_key: 'v' + i, display_name: 'تماشاگر ' + (i + 1), first_seen_ms: now - 1800000, last_seen_ms: now - 10000, active: i < 4 })),
};

const voteResults = (r) => {
  const cand = speakersOf(r).filter((s) => s.is_candidate);
  return { voting_enabled: true, total_votes: 18, candidates: cand.map((s, i) => ({ speaker_id: s.id, name: s.name, team: s.team || '', votes: 9 - i * 3 })), my_vote: null };
};

const json = (res, status, payload, headers = {}) => {
  res.writeHead(status, { 'Content-Type': 'application/json; charset=utf-8', 'Cache-Control': 'no-store', ...headers });
  res.end(JSON.stringify(payload));
};

const body = (req) => new Promise((resolve) => {
  let raw = '';
  req.on('data', (c) => { raw += c; });
  req.on('end', () => { try { resolve(raw ? JSON.parse(raw) : {}); } catch { resolve({}); } });
});

const MIME = { '.html': 'text/html; charset=utf-8', '.js': 'text/javascript; charset=utf-8', '.css': 'text/css; charset=utf-8', '.woff2': 'font/woff2', '.png': 'image/png', '.svg': 'image/svg+xml', '.ico': 'image/x-icon' };

http.createServer(async (req, res) => {
  const { pathname: p } = new URL(req.url, 'http://localhost');
  const cookies = Object.fromEntries((req.headers.cookie || '').split('; ').filter(Boolean).map((c) => c.split('=')));
  const data = req.method === 'GET' ? {} : await body(req);

  if (p.startsWith('/api/')) {
    if (p === '/api/site/meta') return json(res, 200, { ok: true, meta: { registration_enabled: true, support_enabled: true, default_language: 'fa', languages: ['fa', 'en', 'ar'], max_room_capacity: 100, max_rooms_per_user: 10, max_upload_mb: 50, ice_servers: [{ urls: 'stun:stun.l.google.com:19302' }] } });

    if (p === '/api/auth/login') return json(res, 200, { ok: true, user: me }, { 'Set-Cookie': ['mas_session=demo; Path=/; HttpOnly; SameSite=Lax', 'mas_csrf=demo; Path=/', 'mas_logged_out=; Path=/; Max-Age=0'] });
    if (p === '/api/auth/logout') return json(res, 200, { ok: true }, { 'Set-Cookie': ['mas_session=; Path=/; Max-Age=0', 'mas_logged_out=1; Path=/'] });
    if (p === '/api/auth/register') return json(res, 200, { ok: true, user: me, recovery_code: 'ABCDE-FGHIJ-KLMNO-PQRST' }, { 'Set-Cookie': 'mas_session=demo; Path=/' });
    if (p === '/api/auth/me') {
      if (cookies.mas_logged_out === '1') return json(res, 401, { ok: false, error: { code: 'UNAUTHORIZED', message: 'لطفاً وارد شوید.' } });
      return json(res, 200, { ok: true, user: me });
    }
    if (p === '/api/auth/settings' || p === '/api/auth/profile') { Object.assign(me, data); return json(res, 200, { ok: true, user: me }); }
    if (p === '/api/auth/change-password') return json(res, 200, { ok: true });
    if (p === '/api/auth/recovery-code') return json(res, 200, { ok: true, recovery_code: 'ABCDE-FGHIJ-KLMNO-PQRST' });
    if (p === '/api/auth/recover-password') return json(res, 200, { ok: true });

    if (p === '/api/support') {
      if (req.method === 'POST') {
        const ticket = { id: 600 + tickets.length, user_id: 1, username: 'admin', subject: data.subject || 'بدون موضوع', status: 'open', created_at_ms: Date.now(), updated_at_ms: Date.now(), last_message_at_ms: Date.now(), messages: [{ id: 99, sender_id: 1, sender_role: 'user', sender_username: 'admin', message: data.message || '', created_at_ms: Date.now() }] };
        tickets.unshift(ticket);
        return json(res, 200, { ok: true, ticket });
      }
      return json(res, 200, { ok: true, tickets });
    }
    if (p.startsWith('/api/support/')) {
      const ticket = tickets.find((t) => t.id === Number(p.split('/')[3]));
      if (!ticket) return json(res, 404, { ok: false, error: { message: 'تیکت یافت نشد.' } });
      if (p.endsWith('/reply')) { ticket.messages.push({ id: Date.now(), sender_id: 1, sender_role: 'user', sender_username: 'admin', message: data.message || '', created_at_ms: Date.now() }); ticket.status = 'open'; }
      if (p.endsWith('/close')) ticket.status = 'closed';
      return json(res, 200, { ok: true, ticket });
    }

    if (p === '/api/rooms') {
      if (req.method === 'POST') {
        const room = { id: 200 + rooms.length, name: data.name || 'اتاق جدید', room_mode: data.room_mode || 'custom', capacity: data.capacity || 10, global_seconds: data.global_seconds || 300, public_token: 'demo-new', speaker_count: 0 };
        rooms.unshift(room);
        return json(res, 200, { ok: true, room: detail(room) });
      }
      return json(res, 200, { ok: true, rooms: rooms.map(summary) });
    }

    let m = p.match(/^\/api\/rooms\/(\d+)(\/.*)?$/);
    if (m) {
      const room = rooms.find((r) => r.id === Number(m[1]));
      if (!room) return json(res, 404, { ok: false, error: { message: 'اتاق یافت نشد.' } });
      const rest = m[2] || '';
      if (rest === '') {
        if (req.method === 'PUT') Object.assign(room, data);
        if (req.method === 'DELETE') return json(res, 200, { ok: true });
        return json(res, 200, { ok: true, room: detail(room) });
      }
      if (rest === '/timer/state' || rest === '/timer/action') return json(res, 200, { ok: true, state: timerState(room) });
      if (rest === '/votes' || rest === '/votes/reset') return json(res, 200, { ok: true, results: voteResults(room) });
      if (rest.startsWith('/questions')) return json(res, 200, { ok: true, questions });
      if (rest === '/attendance') return json(res, 200, { ok: true, attendance });
      if (rest === '/screen-share') return json(res, 200, { ok: true, session: null });
      if (rest === '/screen-share/start') return json(res, 200, { ok: true, session: { id: 1, active: true, sharer_name: me.account_name } });
      if (rest === '/screen-share/signals') return json(res, 200, { ok: true, signals: [] });
      if (rest === '/screen-share/stop') return json(res, 200, { ok: true });
      if (rest === '/recording/status') return json(res, 200, { ok: true, status: { active: false, session_id: null } });
      if (rest === '/reactions/toggle') return json(res, 200, { ok: true, reactions_enabled: true });
      if (rest.startsWith('/files')) return json(res, 200, { ok: true, files });
      return json(res, 200, { ok: true, room: detail(room) });
    }

    m = p.match(/^\/api\/public\/([\w-]+)(\/.*)?$/);
    if (m) {
      const room = rooms.find((r) => r.public_token === m[1]) || rooms[2];
      const rest = m[2] || '';
      if (rest === '/state') return json(res, 200, { ok: true, state: publicState(room), etag: 'demo' }, { ETag: '"demo"' });
      if (rest === '/votes') return json(res, 200, { ok: true, results: voteResults(room) });
      if (rest === '/questions') return json(res, 200, { ok: true, questions });
      if (rest === '/attendance') return json(res, 200, { ok: true, attendance });
      if (rest === '/screen-share') return json(res, 200, { ok: true, session: null });
      if (rest === '/screen-share/signals') return json(res, 200, { ok: true, signals: [] });
      if (rest === '/reactions') return json(res, 200, { ok: true, reactions: [] });
      return json(res, 200, { ok: true });
    }

    if (p === '/api/admin/stats') return json(res, 200, { ok: true, stats: { users_count: users.length, rooms_count: rooms.length, recordings_count: 4, total_storage_bytes: 73400320, active_users_24h: 2, active_rooms: 1, total_speakers: 17, files_count: 9, open_tickets: 1, storage_quota_bytes: 83886080 } });
    if (p === '/api/admin/users') return json(res, 200, { ok: true, users });
    if (p.startsWith('/api/admin/users/')) {
      const u = users.find((x) => x.id === Number(p.split('/')[4]));
      if (u) {
        if (p.endsWith('/toggle-active')) u.is_active = !u.is_active;
        else if (req.method === 'DELETE') users.splice(users.indexOf(u), 1);
        else Object.assign(u, data);
      }
      return json(res, 200, { ok: true, user: u });
    }
    if (p === '/api/admin/rooms') return json(res, 200, { ok: true, rooms: rooms.map((r) => ({ id: r.id, owner_id: 1, owner_username: 'admin', name: r.name, capacity: r.capacity, speakers_count: r.speaker_count, storage_used_bytes: 5242880, room_mode: r.room_mode, public_enabled: true, created_at_ms: now - 86400000 })) });
    if (p.startsWith('/api/admin/rooms/')) {
      const r = rooms.find((x) => x.id === Number(p.split('/')[4]));
      if (r && req.method === 'PUT') Object.assign(r, data);
      return json(res, 200, { ok: true, room: r ? summary(r) : null });
    }
    if (p === '/api/admin/files') return json(res, 200, { ok: true, files });
    if (p.startsWith('/api/admin/files/')) return json(res, 200, { ok: true });
    if (p === '/api/admin/tickets') return json(res, 200, { ok: true, tickets });
    if (p.startsWith('/api/admin/tickets/')) {
      const ticket = tickets.find((x) => x.id === Number(p.split('/')[4]));
      if (ticket) {
        if (p.endsWith('/reply')) { ticket.messages.push({ id: Date.now(), sender_id: 1, sender_role: 'admin', sender_username: 'admin', message: data.message || '', created_at_ms: Date.now() }); ticket.status = 'answered'; }
        else if (p.endsWith('/status')) ticket.status = data.status || ticket.status;
      }
      return json(res, 200, { ok: true, ticket });
    }
    if (p === '/api/admin/site-settings') {
      if (req.method === 'PUT') Object.assign(siteSettings, data);
      return json(res, 200, { ok: true, settings: siteSettings });
    }
    if (p === '/api/admin/audit-logs') return json(res, 200, { ok: true, logs: [
      { id: 1, actor_username: 'admin', action: 'login', severity: 'info', target_type: 'user', target_id: '1', detail: 'ورود موفق', ip: '192.168.1.10', created_at_ms: now - 600000 },
      { id: 2, actor_username: 'sara', action: 'upload_file', severity: 'warning', target_type: 'file', target_id: '9002', detail: 'آپلود فایل ارائه', ip: '192.168.1.24', created_at_ms: now - 1800000 },
    ] });

    return json(res, 200, { ok: true });
  }

  let filePath = path.join(DIST, p === '/' ? 'index.html' : p);
  if (!filePath.startsWith(DIST)) { res.writeHead(403); return res.end('forbidden'); }
  if (!fs.existsSync(filePath) || fs.statSync(filePath).isDirectory()) filePath = path.join(DIST, 'index.html');
  res.writeHead(200, { 'Content-Type': MIME[path.extname(filePath)] || 'application/octet-stream', 'Cache-Control': 'no-cache' });
  fs.createReadStream(filePath).pipe(res);
}).listen(PORT, '0.0.0.0', () => console.log(`MAS preview → http://127.0.0.1:${PORT} (dist: ${DIST})`));
