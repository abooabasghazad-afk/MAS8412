import React, { createContext, useContext, useEffect, useState } from 'react';
import { api, setCsrfToken } from '../api/client';
import { User } from '../types';
import { setLang, t } from '../i18n';

interface AuthContextType {
  user: User | null;
  loading: boolean;
  login: (username: string, password: string) => Promise<User>;
  register: (payload: any) => Promise<{ user: User; recoveryCode: string }>;
  logout: () => Promise<void>;
  refreshUser: () => Promise<void>;
  updateUser: (patch: Partial<User>) => void;
  authError: string;
}

const AuthContext = createContext<AuthContextType | undefined>(undefined);

export const AuthProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const [user, setUser] = useState<User | null>(null);
  const [loading, setLoading] = useState(true);
  const [authError, setAuthError] = useState('');

  const applyUserPreferences = (nextUser: User | null) => {
    setUser(nextUser);
    if (nextUser?.preferred_language && ['fa', 'en', 'ar'].includes(nextUser.preferred_language)) {
      setLang(nextUser.preferred_language);
    }
  };

  const refreshUser = async () => {
    const maxAttempts = 3;
    try {
      setAuthError('');
      let lastError: any = null;
      for (let attempt = 1; attempt <= maxAttempts; attempt += 1) {
        try {
          const data = await api.get('/api/auth/me');
          if (data?.user) applyUserPreferences(data.user);
          return;
        } catch (err: any) {
          lastError = err;
          if (err?.status === 401) {
            setUser(null);
            setCsrfToken('');
            setAuthError('');
            return;
          }
          if (attempt < maxAttempts) {
            await new Promise((resolve) => window.setTimeout(resolve, attempt * 2500));
          }
        }
      }
      throw lastError || new Error(t('error.connection'));
    } catch (err: any) {
      setAuthError(err?.message || t('error.connection'));
    } finally {
      setLoading(false);
    }
  };

  useEffect(() => { void refreshUser(); }, []);

  const login = async (username: string, password: string) => {
    const data = await api.post('/api/auth/login', { username, password });
    setAuthError('');
    applyUserPreferences(data.user);
    return data.user;
  };

  const register = async (payload: any) => {
    const data = await api.post('/api/auth/register', payload);
    setAuthError('');
    applyUserPreferences(data.user);
    return { user: data.user, recoveryCode: data.recovery_code };
  };

  const logout = async () => {
    try { await api.post('/api/auth/logout'); } finally { setUser(null); setCsrfToken(''); }
  };

  const updateUser = (patch: Partial<User>) => {
    setUser((prev) => {
      if (!prev) return prev;
      const next = { ...prev, ...patch } as User;
      if (patch.preferred_language) setLang(patch.preferred_language);
      return next;
    });
  };

  return (
    <AuthContext.Provider value={{ user, loading, login, register, logout, refreshUser, updateUser, authError }}>
      {children}
    </AuthContext.Provider>
  );
};

export const useAuth = () => {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth must be used within an AuthProvider');
  return context;
};
