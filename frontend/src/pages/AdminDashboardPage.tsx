import React, { useEffect, useState } from 'react';
import { api } from '../api/client';
import { useAuth } from '../context/AuthContext';
import { Link } from 'react-router-dom';
import { AdminStats, AdminUser, AdminRoom, AuditLog } from '../types';
import { formatBytes, formatDate } from '../utils/formatters';

export const AdminDashboardPage: React.FC = () => {
  const { user: currentUser } = useAuth();
  const [search, setSearch] = useState('');
  const [pages, setPages] = useState({ users: 0, rooms: 0, logs: 0 });
  const [stats, setStats] = useState<AdminStats | null>(null);
  const [users, setUsers] = useState<AdminUser[]>([]);
  const [rooms, setRooms] = useState<AdminRoom[]>([]);
  const [logs, setLogs] = useState<AuditLog[]>([]);
  const [activeTab, setActiveTab] = useState<'users' | 'rooms' | 'logs'>('users');
  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string>('');

  const fetchAdminData = async () => {
    try {
      const [statsRes, usersRes, roomsRes, logsRes] = await Promise.all([
        api.get('/api/admin/stats'),
        api.get(`/api/admin/users?limit=50&offset=${pages.users * 50}`),
        api.get(`/api/admin/rooms?limit=50&offset=${pages.rooms * 50}`),
        api.get(`/api/admin/audit-logs?limit=50&offset=${pages.logs * 50}`),
      ]);
      setStats(statsRes.stats);
      setUsers(usersRes.users || []);
      setRooms(roomsRes.rooms || []);
      setLogs(logsRes.logs || []);
    } catch (err: any) {
      setError(err.message || 'خطا در بارگذاری اطلاعات پنل مدیریت.');
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => {
    fetchAdminData();
  }, [pages.users, pages.rooms, pages.logs]);

  const handleToggleUser = async (userId: number) => {
    try {
      await api.post(`/api/admin/users/${userId}/toggle-active`);
      await fetchAdminData();
    } catch (err: any) {
      alert(err.message || 'خطا در تغییر وضعیت کاربر.');
    }
  };

  const changeRole = async (u: AdminUser) => {
    const role = u.role === 'admin' ? 'user' : 'admin';
    if (!confirm(`نقش ${u.username} به ${role === 'admin' ? 'مدیر' : 'کاربر'} تغییر کند؟`)) return;
    try { await api.post(`/api/admin/users/${u.id}/role`, { role }); await fetchAdminData(); }
    catch (err: any) { alert(err.message || 'تغییر نقش انجام نشد.'); }
  };
  const deleteUser = async (u: AdminUser) => {
    if (!confirm(`حساب ${u.username} و همهٔ اتاق‌ها، فایل‌ها و پیام‌های پشتیبانی مرتبط حذف می‌شوند. این عملیات برگشت‌ناپذیر است. ادامه می‌دهید؟`)) return;
    try { await api.delete(`/api/admin/users/${u.id}`); await fetchAdminData(); }
    catch (err: any) { alert(err.message || 'حذف کاربر انجام نشد.'); }
  };
  const deleteRoom = async (r: AdminRoom) => {
    if (!confirm(`اتاق «${r.name}» و فایل‌های آن حذف شوند؟ این عملیات برگشت‌ناپذیر است.`)) return;
    try { await api.delete(`/api/admin/rooms/${r.id}`); await fetchAdminData(); }
    catch (err: any) { alert(err.message || 'حذف اتاق انجام نشد.'); }
  };

  if (loading) {
    return <div className="text-center py-24 text-gray-400 dark:text-slate-500 font-bold">در حال بارگذاری پنل مدیریت…</div>;
  }
  if (error) {
    return <div className="p-8 text-center text-red-600 dark:text-red-400 font-bold">{error}</div>;
  }

  return (
    <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-8">
      <div>
        <h1 className="text-3xl font-black text-gray-900 dark:text-white tracking-tight">پنل مدیریت سامانه (Admin)</h1>
        <p className="text-sm text-gray-500 dark:text-slate-400 mt-1">نظارت بر مصرف منابع، کاربران، جلسات و لاگ‌های امنیتی</p>
      </div>

      {/* کارت‌های آمار کلیدی */}
      {stats && (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <div className="bg-white dark:bg-slate-900 p-6 rounded-3xl border border-gray-100 dark:border-slate-800 shadow-sm space-y-1 transition-colors">
            <span className="text-xs font-bold text-gray-400 dark:text-slate-500">تعداد کل کاربران</span>
            <div className="text-3xl font-black text-blue-600 dark:text-blue-400">{stats.users_count}</div>
          </div>
          <div className="bg-white dark:bg-slate-900 p-6 rounded-3xl border border-gray-100 dark:border-slate-800 shadow-sm space-y-1 transition-colors">
            <span className="text-xs font-bold text-gray-400 dark:text-slate-500">تعداد کل اتاق‌ها</span>
            <div className="text-3xl font-black text-indigo-600 dark:text-indigo-400">{stats.rooms_count}</div>
          </div>
          <div className="bg-white dark:bg-slate-900 p-6 rounded-3xl border border-gray-100 dark:border-slate-800 shadow-sm space-y-1 transition-colors">
            <span className="text-xs font-bold text-gray-400 dark:text-slate-500">ضبط‌های ذخیره‌شده</span>
            <div className="text-3xl font-black text-emerald-600 dark:text-emerald-400">{stats.recordings_count}</div>
          </div>
          <div className="bg-white dark:bg-slate-900 p-6 rounded-3xl border border-gray-100 dark:border-slate-800 shadow-sm space-y-1 transition-colors">
            <span className="text-xs font-bold text-gray-400 dark:text-slate-500">مجموع فضای اشغال‌شده</span>
            <div className="text-3xl font-black text-amber-600 dark:text-amber-400">{formatBytes(stats.total_storage_bytes)}</div>
          </div>
        </div>
      )}

      {/* تب‌های مدیریت */}
      <div className="bg-white dark:bg-slate-900 rounded-3xl border border-gray-100 dark:border-slate-800 shadow-sm overflow-hidden transition-colors">
        <div className="flex border-b border-gray-100 dark:border-slate-800 px-6 pt-4 gap-6 text-sm font-bold">
          <button
            onClick={() => setActiveTab('users')}
            className={`pb-4 border-b-2 transition-all ${
              activeTab === 'users' ? 'border-blue-600 text-blue-600 dark:text-blue-400' : 'border-transparent text-gray-400 hover:text-gray-600 dark:hover:text-slate-300'
            }`}
          >
            کاربران ({users.length})
          </button>
          <button
            onClick={() => setActiveTab('rooms')}
            className={`pb-4 border-b-2 transition-all ${
              activeTab === 'rooms' ? 'border-blue-600 text-blue-600 dark:text-blue-400' : 'border-transparent text-gray-400 hover:text-gray-600 dark:hover:text-slate-300'
            }`}
          >
            اتاق‌ها ({rooms.length})
          </button>
          <button
            onClick={() => setActiveTab('logs')}
            className={`pb-4 border-b-2 transition-all ${
              activeTab === 'logs' ? 'border-blue-600 text-blue-600 dark:text-blue-400' : 'border-transparent text-gray-400 hover:text-gray-600 dark:hover:text-slate-300'
            }`}
          >
            لاگ‌های ممیزی و امنیت ({logs.length})
          </button>
        </div>

        <div className="p-6 overflow-x-auto">
          {activeTab !== 'logs' && <label className="block mb-4 text-xs font-bold text-gray-700 dark:text-slate-300">جست‌وجو در ردیف‌های بارگذاری‌شده
            <input value={search} onChange={(e) => setSearch(e.target.value)} className="block mt-2 w-full max-w-sm p-2 rounded-xl border border-gray-200 dark:border-slate-700 bg-gray-50 dark:bg-slate-800 dark:text-white" />
          </label>}
          {activeTab === 'users' && (
            <table className="w-full text-right border-collapse text-sm">
              <thead>
                <tr className="border-b border-gray-100 dark:border-slate-800 text-xs font-bold text-gray-400 dark:text-slate-500">
                  <th className="pb-3 px-3">شناسه</th>
                  <th className="pb-3 px-3">نام کاربری</th>
                  <th className="pb-3 px-3">نام نمایشی</th>
                  <th className="pb-3 px-3">نقش</th>
                  <th className="pb-3 px-3">اتاق‌ها</th>
                  <th className="pb-3 px-3">فضای مصرفی</th>
                  <th className="pb-3 px-3">وضعیت</th>
                  <th className="pb-3 px-3 text-center">عملیات</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-50 dark:divide-slate-800/60">
                {users.filter((u) => `${u.username} ${u.account_name}`.toLowerCase().includes(search.toLowerCase())).map((u) => (
                  <tr key={u.id} className="hover:bg-gray-50/50 dark:hover:bg-slate-800/40">
                    <td className="py-3 px-3 text-xs text-gray-400 dark:text-slate-500 font-mono">{u.id}</td>
                    <td className="py-3 px-3 font-bold text-gray-800 dark:text-slate-200" dir="ltr">
                      {u.username}
                    </td>
                    <td className="py-3 px-3 text-gray-600 dark:text-slate-400">{u.account_name || '—'}</td>
                    <td className="py-3 px-3">
                      <span
                        className={`px-2 py-0.5 rounded-md text-[11px] font-bold ${
                          u.role === 'admin' ? 'bg-indigo-50 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300' : 'bg-gray-100 dark:bg-slate-800 text-gray-600 dark:text-slate-300'
                        }`}
                      >
                        {u.role === 'admin' ? 'مدیر' : 'کاربر'}
                      </span>
                    </td>
                    <td className="py-3 px-3 text-xs font-bold dark:text-slate-200">{u.rooms_count}</td>
                    <td className="py-3 px-3 text-xs text-gray-500 dark:text-slate-400">{formatBytes(u.storage_used_bytes)}</td>
                    <td className="py-3 px-3">
                      <span
                        className={`px-2 py-0.5 rounded-md text-[11px] font-bold ${
                          u.is_active ? 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300' : 'bg-red-50 dark:bg-red-950/50 text-red-700 dark:text-red-300'
                        }`}
                      >
                        {u.is_active ? 'فعال' : 'مسدود'}
                      </span>
                    </td>
                    <td className="py-3 px-3 text-center">
                      <button
                        onClick={() => handleToggleUser(u.id)}
                        className={`text-xs font-bold px-2 py-1 rounded-lg ${
                          u.is_active ? 'text-red-600 hover:bg-red-50 dark:hover:bg-red-950/40' : 'text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-950/40'
                        }`}
                      >
                        {u.is_active ? 'مسدودسازی' : 'فعال‌سازی'}
                      </button>
                      {u.id !== currentUser?.id && <>
                        <button onClick={() => void changeRole(u)} className="text-xs font-bold px-2 py-1 text-blue-600">{u.role === 'admin' ? 'تنزل نقش' : 'مدیر کردن'}</button>
                        <button onClick={() => void deleteUser(u)} className="text-xs font-bold px-2 py-1 text-red-600">حذف</button>
                      </>}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}

          {activeTab === 'rooms' && (
            <table className="w-full text-right border-collapse text-sm">
              <thead>
                <tr className="border-b border-gray-100 dark:border-slate-800 text-xs font-bold text-gray-400 dark:text-slate-500">
                  <th className="pb-3 px-3">شناسه</th>
                  <th className="pb-3 px-3">نام اتاق</th>
                  <th className="pb-3 px-3">مالک</th>
                  <th className="pb-3 px-3">ظرفیت</th>
                  <th className="pb-3 px-3">سخنرانان</th>
                  <th className="pb-3 px-3">فضای اشغال‌شده</th>
                  <th className="pb-3 px-3">عملیات</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-50 dark:divide-slate-800/60">
                {rooms.filter((r) => `${r.name} ${r.owner_username}`.toLowerCase().includes(search.toLowerCase())).map((r) => (
                  <tr key={r.id} className="hover:bg-gray-50/50 dark:hover:bg-slate-800/40">
                    <td className="py-3 px-3 text-xs text-gray-400 dark:text-slate-500 font-mono">{r.id}</td>
                    <td className="py-3 px-3 font-bold text-gray-800 dark:text-slate-200">{r.name}</td>
                    <td className="py-3 px-3 text-gray-600 dark:text-slate-400" dir="ltr">
                      {r.owner_username}
                    </td>
                    <td className="py-3 px-3 text-xs font-bold dark:text-slate-200">{r.capacity} نفر</td>
                    <td className="py-3 px-3 text-xs text-gray-500 dark:text-slate-400">{r.speakers_count}</td>
                    <td className="py-3 px-3 text-xs text-gray-500 dark:text-slate-400">{formatBytes(r.storage_used_bytes)}</td>
                    <td className="py-3 px-3 whitespace-nowrap"><Link className="text-xs text-blue-600" to={`/rooms/${r.id}`}>مشاهده</Link><button onClick={() => void deleteRoom(r)} className="text-xs px-2 text-red-600">حذف</button></td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}

          {activeTab === 'logs' && (
            <table className="w-full text-right border-collapse text-xs">
              <thead>
                <tr className="border-b border-gray-100 dark:border-slate-800 font-bold text-gray-400 dark:text-slate-500">
                  <th className="pb-3 px-3">زمان</th>
                  <th className="pb-3 px-3">سطح</th>
                  <th className="pb-3 px-3">اقدام</th>
                  <th className="pb-3 px-3">کاربر</th>
                  <th className="pb-3 px-3">آی‌پی (IP)</th>
                  <th className="pb-3 px-3">جزئیات</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-50 dark:divide-slate-800/60 font-mono">
                {logs.map((l) => (
                  <tr key={l.id} className="hover:bg-gray-50/50 dark:hover:bg-slate-800/40">
                    <td className="py-2.5 px-3 text-gray-500 dark:text-slate-400 whitespace-nowrap">{formatDate(l.created_at_ms)}</td>
                    <td className="py-2.5 px-3">
                      <span
                        className={`px-1.5 py-0.5 rounded text-[10px] font-bold ${
                          l.severity === 'warning'
                            ? 'bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300'
                            : l.severity === 'error'
                            ? 'bg-red-50 dark:bg-red-950/50 text-red-700 dark:text-red-300'
                            : 'bg-blue-50 dark:bg-blue-950/50 text-blue-700 dark:text-blue-300'
                        }`}
                      >
                        {l.severity}
                      </span>
                    </td>
                    <td className="py-2.5 px-3 font-bold text-gray-800 dark:text-slate-200">{l.action}</td>
                    <td className="py-2.5 px-3 text-gray-600 dark:text-slate-400">{l.actor_username || 'سیستم'}</td>
                    <td className="py-2.5 px-3 text-gray-400 dark:text-slate-500">{l.ip || '—'}</td>
                    <td className="py-2.5 px-3 text-gray-500 dark:text-slate-400 truncate max-w-xs">{l.detail}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>
        <div className="flex items-center gap-3 border-t border-gray-100 dark:border-slate-800 px-6 py-4 text-sm dark:text-slate-300">
          <button disabled={pages[activeTab] === 0} onClick={() => setPages({ ...pages, [activeTab]: pages[activeTab] - 1 })} className="px-3 py-2 bg-gray-100 dark:bg-slate-800 rounded-xl disabled:opacity-40">صفحهٔ قبل</button>
          <span>صفحهٔ {pages[activeTab] + 1}</span>
          <button disabled={(activeTab === 'users' ? users : activeTab === 'rooms' ? rooms : logs).length < 50} onClick={() => setPages({ ...pages, [activeTab]: pages[activeTab] + 1 })} className="px-3 py-2 bg-gray-100 dark:bg-slate-800 rounded-xl disabled:opacity-40">صفحهٔ بعد</button>
        </div>
      </div>
    </div>
  );
};
