import { useCallback, useEffect, useState } from 'react';
import { StatusBar } from 'expo-status-bar';
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { api, ApiError, apiUrl, type Account, type Session } from './src/api';
import { AuthScreen } from './src/AuthScreen';
import type { ServiceKind } from './src/catalog';
import { HomeScreen } from './src/HomeScreen';
import { ProfileScreen } from './src/ProfileScreen';
import { RequestScreen } from './src/RequestScreen';
import { deleteSession, readSession, writeSession } from './src/session';
import { Brand, Button, colors, Notice, Page } from './src/ui';
import { WorkersScreen } from './src/WorkersScreen';

const tabs = [
  { id: 'home', label: 'Trang chủ' }, { id: 'workers', label: 'Tìm thợ' },
  { id: 'request', label: 'Đăng tin' }, { id: 'account', label: 'Tài khoản' },
] as const;
type Tab = typeof tabs[number]['id'];

function isExpired(error: unknown) {
  return error instanceof ApiError && (error.status === 401 || error.status === 403);
}

function AppContent() {
  const [session, setSession] = useState<Session>();
  const [loading, setLoading] = useState(true);
  const [startupError, setStartupError] = useState('');
  const [attempt, setAttempt] = useState(0);
  const [tab, setTab] = useState<Tab>('home');
  const [requestDraft, setRequestDraft] = useState<{ kind?: ServiceKind | 'unsure'; revision?: number }>();

  useEffect(() => {
    let current = true;
    async function restore() {
      try {
        const stored = await readSession();
        if (!stored) return;
        const { token, server } = JSON.parse(stored) as { token: string; server: string };
        if (server !== apiUrl || !token) {
          await deleteSession();
          return;
        }
        const user = await api<Account>('me', { token });
        if (current) setSession({ token, user });
      } catch (failure) {
        if (isExpired(failure) || failure instanceof SyntaxError) {
          await deleteSession().catch(() => undefined);
        } else if (current) {
          setStartupError(failure instanceof ApiError ? failure.message : 'Chưa khôi phục được phiên đăng nhập.');
        }
      } finally {
        if (current) setLoading(false);
      }
    }
    void restore();
    return () => { current = false; };
  }, [attempt]);

  async function login(next: Session) {
    try {
      await writeSession(JSON.stringify({ token: next.token, server: apiUrl }));
    } catch {
      await api('auth/logout', { method: 'POST', token: next.token }).catch(() => undefined);
      throw new Error('Thiết bị chưa lưu được phiên đăng nhập. Vui lòng thử lại.');
    }
    setTab('home');
    setSession(next);
  }

  const clearSession = useCallback(async () => {
    try {
      await deleteSession();
    } finally {
      setSession(undefined);
      setTab('home');
      setRequestDraft(undefined);
      setStartupError('');
    }
  }, []);

  async function logout() {
    if (!session) return;
    try {
      await api('auth/logout', { method: 'POST', token: session.token });
    } catch (failure) {
      if (!isExpired(failure)) throw failure;
    }
    await clearSession();
  }

  const accountFailure = useCallback((failure: unknown) => {
    if (isExpired(failure)) {
      void clearSession().catch(() => undefined);
      return 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.';
    }
    return failure instanceof ApiError ? failure.message : 'Chưa hoàn tất thao tác. Vui lòng thử lại.';
  }, [clearSession]);

  if (loading) return <View style={styles.center}><ActivityIndicator size="large" color={colors.green} /></View>;
  if (startupError) {
    return (
      <Page>
        <Brand />
        <Notice error>{startupError}</Notice>
        <Button label="Thử lại" onPress={() => {
          setStartupError('');
          setLoading(true);
          setAttempt(attempt + 1);
        }} />
      </Page>
    );
  }
  if (!session) return <AuthScreen onLogin={login} />;
  const canPost = session.user.active_role === 'customer';

  function openRequest(kind?: ServiceKind | 'unsure', fresh = false) {
    setRequestDraft((current) => fresh ? { revision: (current?.revision ?? 0) + 1 } : kind ? { ...current, kind } : current ?? {});
    setTab('request');
  }

  return (
    <>
      {tab === 'home' && <HomeScreen session={session} openAccount={() => setTab('account')}
        openWorkers={() => setTab('workers')} openRequest={openRequest} />}
      {tab === 'workers' && <WorkersScreen token={session.token} />}
      {canPost && requestDraft && (
        <View style={tab === 'request' ? styles.screen : styles.hidden}>
          <RequestScreen key={requestDraft.revision ?? 0} session={session} initialKind={requestDraft.kind} onHome={() => {
            setRequestDraft(undefined);
            setTab('home');
          }} />
        </View>
      )}
      {tab === 'account' && <ProfileScreen session={session}
            onSave={(user) => setSession((current) => current?.token === session.token ? { ...current, user } : current)}
            onLogout={logout} onFailure={accountFailure} />}
      <View accessibilityRole="tablist" style={styles.tabs}>
        {tabs.filter(({ id }) => id !== 'request' || canPost).map(({ id, label }) => (
          <Pressable key={id} accessibilityRole="tab" accessibilityState={{ selected: tab === id }}
            onPress={() => id === 'request' && tab !== id ? openRequest() : setTab(id)} style={[styles.tab, tab === id && styles.selected]}>
            <Text style={[styles.tabText, tab === id && styles.selectedText]}>{label}</Text>
          </Pressable>
        ))}
      </View>
    </>
  );
}

export default function App() {
  return (
    <SafeAreaProvider>
      <SafeAreaView style={styles.app}>
        <StatusBar style="dark" />
        <AppContent />
      </SafeAreaView>
    </SafeAreaProvider>
  );
}

const styles = StyleSheet.create({
  app: { flex: 1, backgroundColor: colors.paper },
  center: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  screen: { flex: 1 },
  hidden: { display: 'none' },
  tabs: { flexDirection: 'row', backgroundColor: colors.white, borderTopWidth: 1,
    borderTopColor: colors.border, gap: 4, paddingHorizontal: 8, paddingVertical: 8 },
  tab: { flex: 1, borderRadius: 12, alignItems: 'center', justifyContent: 'center', minHeight: 46 },
  selected: { backgroundColor: colors.mint },
  tabText: { fontSize: 14, textAlign: 'center', fontWeight: '600', color: colors.muted },
  selectedText: { color: colors.deep, fontWeight: '800' },
});
