import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { api, refreshCsrf, setUnauthorizedHandler } from '../lib/api';
import { configureFormats } from '../lib/format';

const AuthContext = createContext(null);

export const useAuth = () => useContext(AuthContext);

export function AuthProvider({ children }) {
  const [session, setSession] = useState(null);
  const [status, setStatus] = useState('loading'); // loading | guest | ready | offline
  // After an explicit sign-out the next user must not land on the previous user's screen.
  const [signedOut, setSignedOut] = useState(false);
  const queryClient = useQueryClient();

  const accept = useCallback((data) => {
    configureFormats({ currency: data.settings.currency_code, timeZone: data.options.timezone });
    document.title = `${data.settings.store_name} · Inventory`;
    setSession(data);
    setSignedOut(false);
    setStatus('ready');
  }, []);

  const clear = useCallback(() => {
    setSession(null);
    setStatus('guest');
    queryClient.clear();
  }, [queryClient]);

  const refresh = useCallback(async () => {
    try {
      accept(await api.get('me'));
    } catch (error) {
      if (error.status === 401) clear();
      else setStatus('offline');
    }
  }, [accept, clear]);

  useEffect(() => {
    setUnauthorizedHandler(clear);
    refresh();
  }, [clear, refresh]);

  const value = useMemo(
    () => ({
      status,
      signedOut,
      user: session?.user,
      settings: session?.settings,
      options: session?.options,
      refresh,
      can: (...permissions) => permissions.some((p) => session?.user.permissions.includes(p)),
      login: async (credentials) => {
        await refreshCsrf();
        const data = await api.post('login', credentials);
        queryClient.clear();
        accept(data);
      },
      logout: async () => {
        try {
          await api.post('logout');
        } finally {
          setSignedOut(true);
          clear();
        }
      },
    }),
    [status, signedOut, session, refresh, accept, clear, queryClient],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
