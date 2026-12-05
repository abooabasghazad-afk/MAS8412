import React, { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { ThemeToggle } from './ThemeToggle';
import { GuideTourModal } from './GuideTourModal';
import { usePreferences } from '../i18n/preferences';

export const Navbar: React.FC = () => {
  const { user, logout } = useAuth();
  const { t, preferences, update } = usePreferences();
  const navigate = useNavigate();
  const [showGuide, setShowGuide] = useState(false);
  const [showMenu, setShowMenu] = useState(false);

  const handleLogout = async () => {
    await logout();
    navigate('/login');
  };

  return (
    <>
      <header className="sticky top-0 z-40 bg-white/80 dark:bg-slate-900/80 backdrop-blur-md border-b border-gray-100 dark:border-slate-800 shadow-sm transition-colors">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
          <div className="flex items-center gap-6">
            <Link to="/" className="flex items-center gap-2 group">
              <span className="w-10 h-10 rounded-xl bg-blue-600 text-white font-extrabold flex items-center justify-center text-xl shadow-md shadow-blue-600/30 group-hover:scale-105 transition-transform">
                مـاس
              </span>
              <span className="font-extrabold text-lg text-gray-900 dark:text-white tracking-tight hidden lg:inline">
                {t('brand')}
              </span>
            </Link>

            {user && (
              <nav className="hidden lg:flex items-center gap-2">
                <Link
                  to="/rooms"
                  className="px-3 py-1.5 rounded-lg text-sm font-bold text-gray-700 dark:text-slate-200 hover:text-blue-600 dark:hover:text-blue-400 hover:bg-blue-50/60 dark:hover:bg-slate-800 transition-colors"
                >
                  {t('rooms')}
                </Link>
                <Link to="/support" className="px-3 py-1.5 rounded-lg text-sm font-bold text-gray-700 dark:text-slate-200 hover:bg-blue-50 dark:hover:bg-slate-800">{t('support')}</Link>
                <Link to="/settings" className="px-3 py-1.5 rounded-lg text-sm font-bold text-gray-700 dark:text-slate-200 hover:bg-blue-50 dark:hover:bg-slate-800">{t('settings')}</Link>
                {user.role === 'admin' && (
                  <Link
                    to="/admin"
                    className="px-3 py-1.5 rounded-lg text-sm font-bold text-indigo-700 dark:text-indigo-400 hover:text-indigo-900 hover:bg-indigo-50/60 dark:hover:bg-indigo-950/40 transition-colors flex items-center gap-1.5"
                  >
                    <span className="w-2 h-2 rounded-full bg-indigo-600 dark:bg-indigo-400"></span>
                    {t('admin')}
                  </Link>
                )}
              </nav>
            )}
          </div>

          <div className="flex items-center gap-3">
            <button type="button" className="lg:hidden px-3 py-2 rounded-xl border border-gray-200 dark:border-slate-700 text-gray-700 dark:text-slate-200 text-xs font-bold" aria-expanded={showMenu} aria-controls="mobile-navigation" onClick={() => setShowMenu(!showMenu)}>{t('menu')} ☰</button>
            {/* دکمه راهنمای سامانه */}
            <button
              type="button"
              onClick={() => setShowGuide(true)}
              className="px-3 py-1.5 rounded-xl border border-gray-200 dark:border-slate-700 text-xs font-bold text-gray-700 dark:text-slate-200 hover:bg-gray-50 dark:hover:bg-slate-800 flex items-center gap-1.5 transition-colors"
            >
              <span>💡</span>
              <span className="hidden lg:inline">{t('guide')}</span>
            </button>

            <label className="sr-only" htmlFor="navbar-language">{t('language')}</label>
            <select id="navbar-language" value={preferences.language} onChange={(event) => update({ language: event.target.value as 'fa' | 'en' | 'ar' })} className="p-1.5 rounded-xl border border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-gray-700 dark:text-slate-200 text-xs"><option value="fa">فا</option><option value="en">EN</option><option value="ar">عر</option></select>
            {/* سوئیچ حالت تاریک/روشن */}
            <ThemeToggle />

            {user ? (
              <div className="hidden lg:flex items-center gap-3">
                <Link
                  to="/profile"
                  className="flex items-center gap-2 p-1.5 pr-3 pl-2 rounded-xl border border-gray-200 dark:border-slate-700 hover:border-blue-300 dark:hover:border-blue-500 hover:bg-blue-50/30 dark:hover:bg-slate-800 transition-all text-xs"
                >
                  <span className="font-bold text-gray-800 dark:text-slate-200">{user.account_name || user.username}</span>
                  <span className="w-6 h-6 rounded-full bg-blue-100 dark:bg-blue-900/60 text-blue-700 dark:text-blue-300 font-bold flex items-center justify-center text-xs">
                    {user.username.slice(0, 1).toUpperCase()}
                  </span>
                </Link>
                <button
                  onClick={handleLogout}
                  className="px-3 py-1.5 text-xs font-bold text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/30 rounded-xl transition-colors"
                >
                  {t('logout')}
                </button>
              </div>
            ) : (
              <div className="hidden lg:flex items-center gap-2">
                <Link
                  to="/login"
                  className="px-4 py-2 text-sm font-bold text-gray-700 dark:text-slate-200 hover:text-blue-600 dark:hover:text-blue-400 transition-colors"
                >
                  {t('login')}
                </Link>
                <Link
                  to="/register"
                  className="px-4 py-2 text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow-md shadow-blue-600/20 transition-all"
                >
                  {t('register')}
                </Link>
              </div>
            )}
          </div>
        </div>
        {showMenu && <nav id="mobile-navigation" className="lg:hidden flex flex-wrap gap-2 px-4 pb-4 text-sm font-bold text-gray-700 dark:text-slate-200">
          {user ? <>
            <Link onClick={() => setShowMenu(false)} className="p-2" to="/rooms">{t('rooms')}</Link>
            <Link onClick={() => setShowMenu(false)} className="p-2" to="/support">{t('support')}</Link>
            <Link onClick={() => setShowMenu(false)} className="p-2" to="/settings">{t('settings')}</Link>
            <Link onClick={() => setShowMenu(false)} className="p-2" to="/profile">{t('account')}</Link>
            {user.role === 'admin' && <Link onClick={() => setShowMenu(false)} className="p-2" to="/admin">{t('admin')}</Link>}
            <button className="p-2 text-red-600" onClick={() => { setShowMenu(false); void handleLogout(); }}>{t('logout')}</button>
          </> : <>
            <Link onClick={() => setShowMenu(false)} className="p-2" to="/login">{t('login')}</Link>
            <Link onClick={() => setShowMenu(false)} className="p-2" to="/register">{t('register')}</Link>
          </>}
        </nav>}
      </header>

      <GuideTourModal isOpen={showGuide} onClose={() => setShowGuide(false)} />
    </>
  );
};
