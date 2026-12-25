import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react';
import { AppState } from 'react-native';
import { useToast } from '../components/ui/Toast';
import { api } from './api';
import { useAuth } from './AuthContext';

interface NotificationsContextValue {
  unread: number;
  /** Re-reads the unread counter right away (after reading or acting on notifications). */
  refresh: () => Promise<void>;
}

const NotificationsContext = createContext<NotificationsContextValue>({ unread: 0, refresh: async () => {} });

const POLL_MS = 45000;

/**
 * Keeps the unread counter in step with the website: both read the same notification table,
 * so anything created from either side shows up here within one polling interval.
 */
export function NotificationsProvider({ children }: { children: ReactNode }) {
  const { user } = useAuth();
  const toast = useToast();
  const [counter, setCounter] = useState<{ userId: number; count: number } | null>(null);
  const unread = counter?.userId === user?.id ? (counter?.count ?? 0) : 0;
  const activeUser = useRef<number | null>(null);
  const latest = useRef<{ userId: number; id: number } | null>(null);

  const refresh = useCallback(async () => {
    if (!user) return;
    try {
      const { data } = await api.get('/notifications/count');
      if (activeUser.current !== user.id) return;
      const count = Number(data?.count ?? 0);
      const latestId = data?.latest_id != null ? Number(data.latest_id) : null;
      if (latest.current?.userId === user.id && latestId !== null && latestId > latest.current.id && count > 0) {
        toast('لديك إشعار جديد');
      }
      if (latestId !== null) latest.current = { userId: user.id, id: latestId };
      setCounter({ userId: user.id, count });
    } catch {
      // Keep the last known value; the next poll will retry.
    }
  }, [user, toast]);

  useEffect(() => {
    activeUser.current = user?.id ?? null;
    if (!user) {
      latest.current = null;
      void Promise.resolve().then(() => {
        if (activeUser.current === null) setCounter(null);
      });
      return;
    }
    void Promise.resolve().then(() => {
      if (activeUser.current === user.id) return refresh();
    });
    const timer = setInterval(() => void refresh(), POLL_MS);
    const sub = AppState.addEventListener('change', (state) => {
      if (state === 'active') void refresh();
    });
    return () => {
      activeUser.current = null;
      clearInterval(timer);
      sub.remove();
    };
  }, [user, refresh]);

  return <NotificationsContext.Provider value={{ unread, refresh }}>{children}</NotificationsContext.Provider>;
}

export function useNotifications() {
  return useContext(NotificationsContext);
}
