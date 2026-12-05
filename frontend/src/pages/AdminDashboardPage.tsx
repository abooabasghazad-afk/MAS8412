import React, { useCallback, useEffect, useState } from 'react';
import { api } from '../api/client';
import { AdminStats, AdminUser, AdminRoom, AuditLog, SpeechFile, SupportTicket, SiteSettings, RoomMode } from '../types';
import { formatBytes, formatDate } from '../utils/formatters';
import { t, modeLabel, MODE_LABEL_KEY } from '../i18n';
import { Modal } from '../components/Modal';
import { ConfirmDialog } from '../components/ConfirmDialog';
import { useAuth } from '../context/AuthContext';

type Tab = 'stats' | 'users' | 'rooms' | 'files' | 'tickets' | 'settings' | 'logs';

const ROOM_MODES: RoomMode[] = ['debate', 'election', 'presentation', 'class', 'brainstorming', 'custom'];

/** پنل مدیریت حرفه‌ای: کاربران، اتاق‌ها، فایل‌ها، پشتیبانی، تنظیمات سایت و آمار. */
export const AdminDashboardPage: React.FC = () => {
  const { user } = useAuth();
  const [stats, setStats] = useState<AdminStats | null>(null);
  const [users, setUsers] = useState<AdminUser[]>([]);
  const [rooms, setRooms] = useState<AdminRoom[]>([]);
  const [logs, setLogs] = useState<AuditLog[]>([]);
  const [files, setFiles] = useState<SpeechFile[]>([]);
  const [tickets, setTickets] = useState<SupportTicket[]>([]);
  const [settings, setSettings] = useState<SiteSettings | null>(null);
  const [activeTab, setActiveTab] = useState<Tab>('stats');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');

  const [editingUser, setEditingUser] = useState<AdminUser | null>(null);
  const [userForm, setUserForm] = useState({ account_name: '', job: '', age: '', role: 'user', is_active: true });
  const [deletingUser, setDeletingUser] = useState<AdminUser | null>(null);

  const [editingRoom, setEditingRoom] = useState<AdminRoom | null>(null);
  const [roomForm, setRoomForm] = useState({ name: '', capacity: 10, room_mode: 'custom' as RoomMode, public_enabled: false });
  const [deletingRoomId, setDeletingRoomId] = useState<number | null>(null);

  const [deletingFileId, setDeletingFileId] = useState<number | null>(null);

  const [activeTicket, setActiveTicket] = useState<SupportTicket | null>(null);
  const [replyText, setReplyText] = useState('');
  const [ticketBusy, setTicketBusy] = useState(false);

  const fetchAdminData = useCallback(async () => {
    setLoading(true);
    try {
      const [statsRes, usersRes, roomsRes, logsRes] = await Promise.all([
        api.get('/api/admin/stats'),
        api.get('/api/admin/users'),
        api.get('/api/admin/rooms'),
        api.get('/api/admin/audit-logs'),
      ]);
      setStats(statsRes.stats);
      setUsers(usersRes.users || []);
      setRooms(roomsRes.rooms || []);
      setLogs(logsRes.logs || []);
      setError('');
    } catch (err: any) {
      setError(err.message || t('error.generic'));
    } finally {
      setLoading(false);
    }
  }, []);

  const loadFiles = useCallback(async () => {
    try {
      const data = await api.get('/api/admin/files');
      setFiles(data.files || []);
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    }
  }, []);

  const loadTickets = useCallback(async () => {
    try {
      const data = await api.get('/api/admin/tickets');
      setTickets(data.tickets || []);
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    }
  }, []);

  const loadSettings = useCallback(async () => {
    try {
      const data = await api.get('/api/admin/site-settings');
      setSettings(data.settings);
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    }
  }, []);

  useEffect(() => { void fetchAdminData(); }, [fetchAdminData]);

  useEffect(() => {
    if (activeTab === 'files') void loadFiles();
    if (activeTab === 'tickets') void loadTickets();
    if (activeTab === 'settings') void loadSettings();
  }, [activeTab, loadFiles, loadTickets, loadSettings]);

  const toggleUser = async (target: AdminUser) => {
    try {
      await api.post(`/api/admin/users/${target.id}/toggle-active`);
      await fetchAdminData();
    } catch (err: any) {
      setError(err.message || t('error.generic'));
    }
  };

  const openUserEditor = (target: AdminUser) => {
    setEditingUser(target);
    setUserForm({
      account_name: target.account_name || '',
      job: (target as any).job || '',
      age: target.age ? String(target.age) : '',
      role: target.role,
      is_active: target.is_active,
    });
  };

  const saveUser = async () => {
    if (!editingUser) return;
    try {
      await api.put(`/api/admin/users/${editingUser.id}`, {
        account_name: userForm.account_name,
        job: userForm.job,
        age: userForm.age ? parseInt(userForm.age, 10) : null,
        role: userForm.role,
        is_active: userForm.is_active,
      });
      setEditingUser(null);
      setNotice(t('common.saved'));
      await fetchAdminData();
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    }
  };

  const deleteUser = async () => {
    if (!deletingUser) return;
    try {
      await api.delete(`/api/admin/users/${deletingUser.id}`);
      setDeletingUser(null);
      await fetchAdminData();
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    }
  };

  const openRoomEditor = (room: AdminRoom) => {
    setEditingRoom(room);
    setRoomForm({
      name: room.name,
      capacity: room.capacity,
      room_mode: (room.room_mode as RoomMode) || 'custom',
      public_enabled: Boolean(room.public_enabled),
    });
  };

  const saveRoom = async () => {
    if (!editingRoom) return;
    try {
      await api.put(`/api/admin/rooms/${editingRoom.id}`, {
        name: roomForm.name,
        capacity: roomForm.capacity,
        room_mode: roomForm.room_mode,
        public_enabled: roomForm.public_enabled,
      });
      setEditingRoom(null);
      setNotice(t('common.saved'));
      await fetchAdminData();
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    }
  };

  const deleteRoom = async () => {
    if (!deletingRoomId) return;
    try {
      await api.delete(`/api/admin/rooms/${deletingRoomId}`);
      setDeletingRoomId(null);
      await fetchAdminData();
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    }
  };

  const deleteFile = async () => {
    if (!deletingFileId) return;
    try {
      await api.delete(`/api/admin/files/${deletingFileId}`);
      setDeletingFileId(null);
      await loadFiles();
      await fetchAdminData();
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    }
  };

  const openTicket = async (ticket: SupportTicket) => {
    setTicketBusy(true);
    try {
      const data = await api.get(`/api/admin/tickets/${ticket.id}`);
      setActiveTicket(data.ticket);
      setReplyText('');
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    } finally {
      setTicketBusy(false);
    }
  };

  const replyTicket = async () => {
    if (!activeTicket || !replyText.trim()) return;
    setTicketBusy(true);
    try {
      const data = await api.post(`/api/admin/tickets/${activeTicket.id}/reply`, { message: replyText });
      setActiveTicket(data.ticket);
      setReplyText('');
      await loadTickets();
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    } finally {
      setTicketBusy(false);
    }
  };

  const setTicketStatus = async (status: string) => {
    if (!activeTicket) return;
    setTicketBusy(true);
    try {
      const data = await api.post(`/api/admin/tickets/${activeTicket.id}/status`, { status });
      setActiveTicket(data.ticket);
      await loadTickets();
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    } finally {
      setTicketBusy(false);
    }
  };

  const saveSettings = async () => {
    if (!settings) return;
    try {
      const data = await api.put('/api/admin/site-settings', settings);
      setSettings(data.settings);
      setNotice(t('admin.settings.saved'));
    } catch (err: any) {
      setError(err?.message || t('error.generic'));
    }
  };

  const updateSetting = (key: keyof SiteSettings, value: any) => {
    setSettings((prev) => (prev ? { ...prev, [key]: value } : prev));
  };

  if (loading && !stats) {
    return <div className="text-center py-24 text-gray-400 dark:text-slate-500 font-bold">{t('common.loading')}</div>;
  }
  if (error && !stats) {
    return <div className="p-8 text-center text-red-600 dark:text-red-400 font-bold">{error}</div>;
  }

  const tabs: { key: Tab; label: string; badge?: number }[] = [
    { key: 'stats', label: t('admin.tabs.stats') },
    { key: 'users', label: t('admin.tabs.users'), badge: users.length },
    { key: 'rooms', label: t('admin.tabs.rooms'), badge: rooms.length },
    { key: 'files', label: t('admin.tabs.files'), badge: files.length },
    { key: 'tickets', label: t('admin.tabs.tickets'), badge: tickets.filter((x) => x.status === 'open').length },
    { key: 'settings', label: t('admin.tabs.settings') },
    { key: 'logs', label: t('admin.tabs.logs') },
  ];

  const card = 'bg-white dark:bg-slate-900 p-6 rounded-3xl border border-gray-100 dark:border-slate-800 shadow-sm';
  const input = 'w-full px-3 py-2 bg-gray-50 dark:bg-slate-800 border border-gray-200 dark:border-slate-700 text-gray-900 dark:text-white rounded-xl text-sm outline-none';

  return (
    <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-3xl font-black text-gray-900 dark:text-white tracking-tight">{t('admin.title')}</h1>
          <p className="text-sm text-gray-500 dark:text-slate-400 mt-1">{t('admin.subtitle')}</p>
        </div>
        <button onClick={() => void fetchAdminData()} className="px-4 py-2 rounded-xl border border-gray-200 dark:border-slate-700 text-xs font-bold text-gray-700 dark:text-slate-200">
          {t('common.refresh')}
        </button>
      </div>

      {error && <div className="p-4 bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-sm font-bold rounded-2xl">{error}</div>}
      {notice && <div className="p-4 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300 text-sm font-bold rounded-2xl">{notice}</div>}

      {stats && (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          {[
            { label: t('admin.stats.users'), value: stats.users_count, color: 'text-blue-600 dark:text-blue-400' },
            { label: t('admin.stats.rooms'), value: stats.rooms_count, color: 'text-indigo-600 dark:text-indigo-400' },
            { label: t('admin.stats.recordings'), value: stats.recordings_count, color: 'text-emerald-600 dark:text-emerald-400' },
            { label: t('admin.stats.storage'), value: formatBytes(stats.total_storage_bytes), color: 'text-amber-600 dark:text-amber-400' },
            { label: t('admin.stats.activeUsers'), value: stats.active_users_24h ?? 0, color: 'text-sky-600 dark:text-sky-400' },
            { label: t('admin.stats.activeRooms'), value: stats.active_rooms ?? 0, color: 'text-rose-600 dark:text-rose-400' },
            { label: t('admin.stats.openTickets'), value: stats.open_tickets ?? 0, color: 'text-fuchsia-600 dark:text-fuchsia-400' },
            { label: t('admin.tabs.files'), value: stats.files_count ?? 0, color: 'text-teal-600 dark:text-teal-400' },
          ].map((item) => (
            <div key={item.label} className={`${card} space-y-1`}>
              <span className="text-xs font-bold text-gray-400 dark:text-slate-500">{item.label}</span>
              <div className={`text-2xl font-black ${item.color}`}>{item.value}</div>
            </div>
          ))}
        </div>
      )}

      <div className="bg-white dark:bg-slate-900 rounded-3xl border border-gray-100 dark:border-slate-800 shadow-sm overflow-hidden transition-colors">
        <div className="flex overflow-x-auto border-b border-gray-100 dark:border-slate-800 px-4 sm:px-6 pt-4 gap-4 sm:gap-6 text-sm font-bold">
          {tabs.map((tab) => (
            <button
              key={tab.key}
              onClick={() => setActiveTab(tab.key)}
              className={`pb-4 whitespace-nowrap border-b-2 transition-all ${
                activeTab === tab.key ? 'border-blue-600 text-blue-600 dark:text-blue-400' : 'border-transparent text-gray-400 hover:text-gray-600 dark:hover:text-slate-300'
              }`}
            >
              {tab.label}
              {typeof tab.badge === 'number' ? ` (${tab.badge})` : ''}
            </button>
          ))}
        </div>

        <div className="p-4 sm:p-6 overflow-x-auto">
          {activeTab === 'stats' && (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div className={card}>
                <h3 className="font-bold text-gray-800 dark:text-slate-100 mb-2">{t('admin.stats.storage')}</h3>
                <p className="text-3xl font-black text-amber-600 dark:text-amber-400">{formatBytes(stats?.total_storage_bytes ?? 0)}</p>
                <p className="text-xs text-gray-500 dark:text-slate-400 mt-2">{t('admin.stats.users')}: {stats?.users_count ?? 0} · {t('admin.stats.rooms')}: {stats?.rooms_count ?? 0}</p>
              </div>
              <div className={card}>
                <h3 className="font-bold text-gray-800 dark:text-slate-100 mb-2">{t('admin.stats.activeUsers')}</h3>
                <p className="text-3xl font-black text-sky-600 dark:text-sky-400">{stats?.active_users_24h ?? 0}</p>
                <p className="text-xs text-gray-500 dark:text-slate-400 mt-2">{t('admin.stats.openTickets')}: {stats?.open_tickets ?? 0}</p>
              </div>
            </div>
          )}

          {activeTab === 'users' && (
            <table className="w-full text-start border-collapse text-sm">
              <thead>
                <tr className="border-b border-gray-100 dark:border-slate-800 text-xs font-bold text-gray-400 dark:text-slate-500">
                  <th className="pb-3 px-3 text-start">#</th>
                  <th className="pb-3 px-3 text-start">{t('auth.login.username')}</th>
                  <th className="pb-3 px-3 text-start">{t('profile.accountName')}</th>
                  <th className="pb-3 px-3 text-start">{t('admin.users.role')}</th>
                  <th className="pb-3 px-3 text-start">{t('rooms.title')}</th>
                  <th className="pb-3 px-3 text-start">{t('profile.storage')}</th>
                  <th className="pb-3 px-3 text-start">{t('common.status')}</th>
                  <th className="pb-3 px-3 text-center">{t('common.actions')}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-50 dark:divide-slate-800/60">
                {users.map((u) => (
                  <tr key={u.id} className="hover:bg-gray-50/50 dark:hover:bg-slate-800/40">
                    <td className="py-3 px-3 text-xs text-gray-400 dark:text-slate-500 font-mono">{u.id}</td>
                    <td className="py-3 px-3 font-bold text-gray-800 dark:text-slate-200" dir="ltr">{u.username}</td>
                    <td className="py-3 px-3 text-gray-600 dark:text-slate-400">{u.account_name || '—'}</td>
                    <td className="py-3 px-3">
                      <span className={`px-2 py-0.5 rounded-md text-[11px] font-bold ${u.role === 'admin' ? 'bg-indigo-50 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300' : 'bg-gray-100 dark:bg-slate-800 text-gray-600 dark:text-slate-300'}`}>
                        {u.role === 'admin' ? t('support.admin') : t('admin.users.role') === 'Role' ? 'User' : t("کاربر")}
                      </span>
                    </td>
                    <td className="py-3 px-3 text-xs font-bold dark:text-slate-200">{u.rooms_count}</td>
                    <td className="py-3 px-3 text-xs text-gray-500 dark:text-slate-400">{formatBytes(u.storage_used_bytes)}</td>
                    <td className="py-3 px-3">
                      <span className={`px-2 py-0.5 rounded-md text-[11px] font-bold ${u.is_active ? 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300' : 'bg-red-50 dark:bg-red-950/50 text-red-700 dark:text-red-300'}`}>
                        {u.is_active ? t('admin.users.active') : t('admin.users.inactive')}
                      </span>
                    </td>
                    <td className="py-3 px-3">
                      <div className="flex items-center justify-center gap-2 text-xs font-bold">
                        <button onClick={() => void toggleUser(u)} className={u.is_active ? 'text-amber-600 hover:underline' : 'text-emerald-600 hover:underline'}>
                          {t('admin.users.toggle')}
                        </button>
                        <button onClick={() => openUserEditor(u)} className="text-blue-600 dark:text-blue-400 hover:underline">{t('common.edit')}</button>
                        <button onClick={() => setDeletingUser(u)} disabled={u.id === user?.id} className="text-red-600 hover:underline disabled:opacity-40">{t('common.delete')}</button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}

          {activeTab === 'rooms' && (
            <table className="w-full text-start border-collapse text-sm">
              <thead>
                <tr className="border-b border-gray-100 dark:border-slate-800 text-xs font-bold text-gray-400 dark:text-slate-500">
                  <th className="pb-3 px-3 text-start">#</th>
                  <th className="pb-3 px-3 text-start">{t('room.form.name')}</th>
                  <th className="pb-3 px-3 text-start">{t('detail.mode')}</th>
                  <th className="pb-3 px-3 text-start">{t('rooms.title')}</th>
                  <th className="pb-3 px-3 text-start">{t('rooms.capacity')}</th>
                  <th className="pb-3 px-3 text-start">{t('speaker.title')}</th>
                  <th className="pb-3 px-3 text-start">{t('profile.storage')}</th>
                  <th className="pb-3 px-3 text-center">{t('common.actions')}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-50 dark:divide-slate-800/60">
                {rooms.map((r) => (
                  <tr key={r.id} className="hover:bg-gray-50/50 dark:hover:bg-slate-800/40">
                    <td className="py-3 px-3 text-xs text-gray-400 dark:text-slate-500 font-mono">{r.id}</td>
                    <td className="py-3 px-3 font-bold text-gray-800 dark:text-slate-200">{r.name}</td>
                    <td className="py-3 px-3 text-xs text-indigo-700 dark:text-indigo-300 font-bold">{modeLabel(r.room_mode)}</td>
                    <td className="py-3 px-3 text-gray-600 dark:text-slate-400" dir="ltr">{r.owner_username}</td>
                    <td className="py-3 px-3 text-xs font-bold dark:text-slate-200">{r.capacity}</td>
                    <td className="py-3 px-3 text-xs text-gray-500 dark:text-slate-400">{r.speakers_count}</td>
                    <td className="py-3 px-3 text-xs text-gray-500 dark:text-slate-400">{formatBytes(r.storage_used_bytes)}</td>
                    <td className="py-3 px-3">
                      <div className="flex items-center justify-center gap-2 text-xs font-bold">
                        <button onClick={() => openRoomEditor(r)} className="text-blue-600 dark:text-blue-400 hover:underline">{t('common.edit')}</button>
                        <button onClick={() => setDeletingRoomId(r.id)} className="text-red-600 hover:underline">{t('common.delete')}</button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}

          {activeTab === 'files' && (
            <table className="w-full text-start border-collapse text-sm">
              <thead>
                <tr className="border-b border-gray-100 dark:border-slate-800 text-xs font-bold text-gray-400 dark:text-slate-500">
                  <th className="pb-3 px-3 text-start">{t('admin.files.name')}</th>
                  <th className="pb-3 px-3 text-start">{t('admin.files.room')}</th>
                  <th className="pb-3 px-3 text-start">{t('admin.files.size')}</th>
                  <th className="pb-3 px-3 text-start">{t('common.created')}</th>
                  <th className="pb-3 px-3 text-center">{t('common.actions')}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-50 dark:divide-slate-800/60">
                {files.map((f) => (
                  <tr key={f.id} className="hover:bg-gray-50/50 dark:hover:bg-slate-800/40">
                    <td className="py-3 px-3 font-bold text-gray-800 dark:text-slate-200 max-w-xs truncate">{f.filename}</td>
                    <td className="py-3 px-3 text-xs text-gray-500 dark:text-slate-400">{f.room_id}</td>
                    <td className="py-3 px-3 text-xs text-gray-500 dark:text-slate-400">{formatBytes(f.size_bytes)}</td>
                    <td className="py-3 px-3 text-xs text-gray-500 dark:text-slate-400 whitespace-nowrap">{formatDate(f.created_at_ms)}</td>
                    <td className="py-3 px-3 text-center">
                      <button onClick={() => setDeletingFileId(f.id)} className="text-xs font-bold text-red-600 hover:underline">{t('common.delete')}</button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}

          {activeTab === 'tickets' && (
            <div className="space-y-2">
              {tickets.length === 0 && <p className="text-sm text-gray-500 dark:text-slate-400 py-6 text-center">{t('admin.tickets.empty')}</p>}
              {tickets.map((ticket) => (
                <button
                  key={ticket.id}
                  type="button"
                  onClick={() => void openTicket(ticket)}
                  className="w-full text-start p-3 rounded-2xl border border-gray-100 dark:border-slate-800 hover:bg-gray-50 dark:hover:bg-slate-800/50 flex items-center justify-between gap-3"
                >
                  <div className="min-w-0">
                    <p className="font-bold text-sm text-gray-900 dark:text-white truncate">{ticket.subject}</p>
                    <p className="text-[11px] text-gray-500 dark:text-slate-400">
                      {ticket.username || `${t('admin.tickets.user')} #${ticket.user_id}`} · {formatDate(ticket.last_message_at_ms)}
                    </p>
                  </div>
                  <span className={`px-2 py-0.5 rounded-lg text-[11px] font-bold ${
                    ticket.status === 'open'
                      ? 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300'
                      : ticket.status === 'answered'
                      ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300'
                      : 'bg-gray-100 text-gray-600 dark:bg-slate-800 dark:text-slate-300'
                  }`}>
                    {t(`support.status.${ticket.status}`)}
                  </span>
                </button>
              ))}
            </div>
          )}

          {activeTab === 'settings' && settings && (
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div className={`${card} space-y-3`}>
                <label className="flex items-center justify-between gap-3 text-sm font-bold text-gray-800 dark:text-slate-200">
                  {t('admin.settings.registration')}
                  <input type="checkbox" checked={Boolean(settings.registration_enabled)} onChange={(e) => updateSetting('registration_enabled', e.target.checked)} className="w-4 h-4 text-blue-600 rounded" />
                </label>
                <label className="flex items-center justify-between gap-3 text-sm font-bold text-gray-800 dark:text-slate-200">
                  {t('admin.settings.support')}
                  <input type="checkbox" checked={Boolean(settings.support_enabled)} onChange={(e) => updateSetting('support_enabled', e.target.checked)} className="w-4 h-4 text-blue-600 rounded" />
                </label>
                <div>
                  <label className="block text-xs font-bold text-gray-500 dark:text-slate-400 mb-1">{t('admin.settings.defaultLanguage')}</label>
                  <select value={settings.default_language} onChange={(e) => updateSetting('default_language', e.target.value)} className={input}>
                    <option value="fa">فارسی</option>
                    <option value="en">English</option>
                    <option value="ar">العربية</option>
                  </select>
                </div>
              </div>
              <div className={`${card} space-y-3`}>
                {([
                  ['max_rooms_per_user', 'admin.settings.maxRooms'],
                  ['min_room_capacity', 'admin.settings.minCapacity'],
                  ['max_room_capacity', 'admin.settings.maxCapacity'],
                  ['max_upload_mb', 'admin.settings.maxUpload'],
                  ['max_room_storage_mb', 'admin.settings.roomStorage'],
                  ['max_user_storage_mb', 'admin.settings.userStorage'],
                ] as const).map(([key, labelKey]) => (
                  <div key={key}>
                    <label className="block text-xs font-bold text-gray-500 dark:text-slate-400 mb-1">{t(labelKey)}</label>
                    <input
                      type="number"
                      min={1}
                      value={Number((settings as any)[key] ?? 0)}
                      onChange={(e) => updateSetting(key as keyof SiteSettings, parseInt(e.target.value, 10) || 0)}
                      className={input}
                    />
                  </div>
                ))}
              </div>
              <div className="md:col-span-2 flex justify-end">
                <button onClick={() => void saveSettings()} className="px-6 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold rounded-xl">
                  {t('common.save')}
                </button>
              </div>
            </div>
          )}

          {activeTab === 'logs' && (
            <table className="w-full text-start border-collapse text-xs">
              <thead>
                <tr className="border-b border-gray-100 dark:border-slate-800 font-bold text-gray-400 dark:text-slate-500">
                  <th className="pb-3 px-3 text-start">{t('common.created')}</th>
                  <th className="pb-3 px-3 text-start">{t('common.status')}</th>
                  <th className="pb-3 px-3 text-start">{t('common.actions')}</th>
                  <th className="pb-3 px-3 text-start">{t('support.you')}</th>
                  <th className="pb-3 px-3 text-start">IP</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-50 dark:divide-slate-800/60 font-mono">
                {logs.map((l) => (
                  <tr key={l.id}>
                    <td className="py-2.5 px-3 text-gray-500 dark:text-slate-400 whitespace-nowrap">{formatDate(l.created_at_ms)}</td>
                    <td className="py-2.5 px-3 font-bold text-gray-700 dark:text-slate-300">{l.severity}</td>
                    <td className="py-2.5 px-3 font-bold text-gray-800 dark:text-slate-200">{l.action}</td>
                    <td className="py-2.5 px-3 text-gray-600 dark:text-slate-400">{l.actor_username || '—'}</td>
                    <td className="py-2.5 px-3 text-gray-400 dark:text-slate-500">{l.ip || '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>
      </div>

      {/* ویرایش کاربر */}
      <Modal isOpen={Boolean(editingUser)} onClose={() => setEditingUser(null)} title={t('admin.users.edit')} maxWidth="max-w-md">
        <div className="space-y-3">
          <div>
            <label className="block text-xs font-bold text-gray-700 dark:text-slate-300 mb-1">{t('profile.accountName')}</label>
            <input value={userForm.account_name} onChange={(e) => setUserForm({ ...userForm, account_name: e.target.value })} className={input} />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-bold text-gray-700 dark:text-slate-300 mb-1">{t('profile.job')}</label>
              <input value={userForm.job} onChange={(e) => setUserForm({ ...userForm, job: e.target.value })} className={input} />
            </div>
            <div>
              <label className="block text-xs font-bold text-gray-700 dark:text-slate-300 mb-1">{t('profile.age')}</label>
              <input type="number" min={1} max={120} value={userForm.age} onChange={(e) => setUserForm({ ...userForm, age: e.target.value })} className={input} />
            </div>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-bold text-gray-700 dark:text-slate-300 mb-1">{t('admin.users.role')}</label>
              <select value={userForm.role} onChange={(e) => setUserForm({ ...userForm, role: e.target.value })} className={input}>
                <option value="user">user</option>
                <option value="admin">admin</option>
              </select>
            </div>
            <label className="flex items-center gap-2 mt-6 text-xs font-bold text-gray-700 dark:text-slate-300">
              <input type="checkbox" checked={userForm.is_active} onChange={(e) => setUserForm({ ...userForm, is_active: e.target.checked })} className="w-4 h-4 text-blue-600 rounded" />
              {t('admin.users.active')}
            </label>
          </div>
          <div className="flex justify-end gap-2 pt-2">
            <button onClick={() => setEditingUser(null)} className="px-4 py-2 rounded-xl border border-gray-200 dark:border-slate-700 text-xs font-bold text-gray-600 dark:text-slate-300">{t('common.cancel')}</button>
            <button onClick={() => void saveUser()} className="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">{t('common.save')}</button>
          </div>
        </div>
      </Modal>

      {/* ویرایش اتاق */}
      <Modal isOpen={Boolean(editingRoom)} onClose={() => setEditingRoom(null)} title={t('admin.rooms.edit')} maxWidth="max-w-md">
        <div className="space-y-3">
          <div>
            <label className="block text-xs font-bold text-gray-700 dark:text-slate-300 mb-1">{t('room.form.name')}</label>
            <input value={roomForm.name} onChange={(e) => setRoomForm({ ...roomForm, name: e.target.value })} className={input} />
          </div>
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-xs font-bold text-gray-700 dark:text-slate-300 mb-1">{t('rooms.capacity')}</label>
              <input type="number" min={1} max={1000} value={roomForm.capacity} onChange={(e) => setRoomForm({ ...roomForm, capacity: parseInt(e.target.value, 10) || 1 })} className={input} />
            </div>
            <div>
              <label className="block text-xs font-bold text-gray-700 dark:text-slate-300 mb-1">{t('detail.mode')}</label>
              <select value={roomForm.room_mode} onChange={(e) => setRoomForm({ ...roomForm, room_mode: e.target.value as RoomMode })} className={input}>
                {ROOM_MODES.map((m) => (
                  <option key={m} value={m}>{t(MODE_LABEL_KEY[m])}</option>
                ))}
              </select>
            </div>
          </div>
          <label className="flex items-center gap-2 text-xs font-bold text-gray-700 dark:text-slate-300">
            <input type="checkbox" checked={roomForm.public_enabled} onChange={(e) => setRoomForm({ ...roomForm, public_enabled: e.target.checked })} className="w-4 h-4 text-blue-600 rounded" />
            {t('room.form.public')}
          </label>
          <div className="flex justify-end gap-2 pt-2">
            <button onClick={() => setEditingRoom(null)} className="px-4 py-2 rounded-xl border border-gray-200 dark:border-slate-700 text-xs font-bold text-gray-600 dark:text-slate-300">{t('common.cancel')}</button>
            <button onClick={() => void saveRoom()} className="px-5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold">{t('common.save')}</button>
          </div>
        </div>
      </Modal>

      {/* تیکت */}
      <Modal isOpen={Boolean(activeTicket)} onClose={() => setActiveTicket(null)} title={activeTicket?.subject || t('support.title')} maxWidth="max-w-2xl">
        {activeTicket && (
          <div className="space-y-3">
            <div className="flex items-center justify-between">
              <span className="text-xs text-gray-500 dark:text-slate-400">{activeTicket.username || t('admin.tickets.user')}</span>
              <div className="flex items-center gap-2">
                <span className={`px-2 py-0.5 rounded-lg text-[11px] font-bold bg-gray-100 dark:bg-slate-800 text-gray-600 dark:text-slate-300`}>{t(`support.status.${activeTicket.status}`)}</span>
                {activeTicket.status !== 'closed' ? (
                  <button onClick={() => void setTicketStatus('closed')} disabled={ticketBusy} className="text-xs font-bold text-red-600 hover:underline">{t('admin.tickets.close')}</button>
                ) : (
                  <button onClick={() => void setTicketStatus('open')} disabled={ticketBusy} className="text-xs font-bold text-emerald-600 hover:underline">{t('admin.tickets.reopen')}</button>
                )}
              </div>
            </div>
            <div className="max-h-72 overflow-y-auto space-y-2">
              {(activeTicket.messages || []).map((m) => (
                <div key={m.id} className={`rounded-2xl p-3 text-sm border ${m.sender_role === 'admin' ? 'bg-blue-50 dark:bg-blue-950/30 border-blue-100 dark:border-blue-900' : 'bg-gray-50 dark:bg-slate-800 border-gray-100 dark:border-slate-700'}`}>
                  <div className="flex items-center justify-between text-[11px] font-bold text-gray-500 dark:text-slate-400 mb-1">
                    <span>{m.sender_role === 'admin' ? t('support.admin') : m.sender_username || t('support.you')}</span>
                    <span>{formatDate(m.created_at_ms)}</span>
                  </div>
                  <p className="whitespace-pre-wrap text-gray-800 dark:text-slate-100">{m.message}</p>
                </div>
              ))}
            </div>
            <div className="flex items-end gap-2">
              <textarea value={replyText} onChange={(e) => setReplyText(e.target.value)} rows={2} className={input} placeholder={t('support.replyPlaceholder')} />
              <button onClick={() => void replyTicket()} disabled={ticketBusy || !replyText.trim()} className="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold disabled:opacity-50">
                {t('support.send')}
              </button>
            </div>
          </div>
        )}
      </Modal>

      <ConfirmDialog
        isOpen={Boolean(deletingUser)}
        onClose={() => setDeletingUser(null)}
        onConfirm={deleteUser}
        title={t('admin.users.delete')}
        message={t('admin.users.deleteConfirm')}
      />
      <ConfirmDialog
        isOpen={Boolean(deletingRoomId)}
        onClose={() => setDeletingRoomId(null)}
        onConfirm={deleteRoom}
        title={t('admin.rooms.delete')}
        message={t('rooms.deleteConfirm')}
      />
      <ConfirmDialog
        isOpen={Boolean(deletingFileId)}
        onClose={() => setDeletingFileId(null)}
        onConfirm={deleteFile}
        title={t('admin.files.delete')}
        message={t('admin.files.deleteConfirm')}
      />
    </div>
  );
};
