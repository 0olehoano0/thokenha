import { useCallback, useEffect, useRef, useState } from 'react';
import { StatusBar } from 'expo-status-bar';
import { ActivityIndicator, AppState, Pressable, StyleSheet, Text, View } from 'react-native';
import { SafeAreaProvider, SafeAreaView } from 'react-native-safe-area-context';
import { api, ApiError, apiUrl, type Account, type Session } from './src/api';
import { AuthScreen } from './src/AuthScreen';
import type { ServiceKind } from './src/catalog';
import { FindJobsScreen } from './src/FindJobsScreen';
import { HomeScreen } from './src/HomeScreen';
import { ProfileScreen } from './src/ProfileScreen';
import { RequestScreen } from './src/RequestScreen';
import { deleteSession, readSession, writeSession } from './src/session';
import { Brand, Button, colors, Notice, Page } from './src/ui';
import { WorkersScreen } from './src/WorkersScreen';
import { useWelcomeImage, WelcomeHero } from './src/WelcomeHero';

const tabs = [
  { id: 'home', label: 'Trang chủ' }, { id: 'browse', label: 'Tìm thợ' },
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
  const [jobKind, setJobKind] = useState<ServiceKind>();
  const accountRevision = useRef(0);
  const token = session?.token;
  const welcomeImage = useWelcomeImage();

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
      setJobKind(undefined);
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

  const saveAccount = useCallback((user: Account) => {
    accountRevision.current += 1;
    setSession((current) => current && current.token === token ? { ...current, user } : current);
  }, [token]);

  useEffect(() => {
    if (!token) return;
    let active = true;
    function refreshAccount() {
      const revision = ++accountRevision.current;
      void api<Account>('me', { token }).then((user) => {
        if (active && revision === accountRevision.current) {
          setSession((current) => current && current.token === token ? { ...current, user } : current);
        }
      }).catch((failure: unknown) => {
        if (active && revision === accountRevision.current && isExpired(failure)) accountFailure(failure);
      });
    }
    refreshAccount();
    const subscription = AppState.addEventListener('change', (state) => {
      if (state === 'active') refreshAccount();
    });
    return () => { active = false; subscription.remove(); };
  }, [token, tab, accountFailure]);

  if (loading) return (
    <Page>
      <Brand />
      <WelcomeHero image={welcomeImage} compact title="Thợ gần nhà, việc khó có người lo" />
      <ActivityIndicator size="large" color={colors.green} accessibilityLabel="Đang mở ứng dụng" />
    </Page>
  );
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
  if (!session) return <AuthScreen onLogin={login} welcomeImage={welcomeImage} />;
  const canPost = session.user.active_role !== 'worker' || session.user.worker_status !== 'approved';
  const currentTab = !canPost && tab === 'request' ? 'home' : tab;

  function openRequest(kind?: ServiceKind | 'unsure', fresh = false) {
    setRequestDraft((current) => fresh ? { revision: (current?.revision ?? 0) + 1 } : kind ? { ...current, kind } : current ?? {});
    setTab('request');
  }

  function openJobs(kind?: ServiceKind) {
    setJobKind(kind);
    setTab('browse');
  }

  return (
    <>
      {currentTab === 'home' && <HomeScreen session={session} canPost={canPost} welcomeImage={welcomeImage} openAccount={() => setTab('account')}
        openWorkers={() => setTab('browse')} openJobs={openJobs} openRequest={openRequest} />}
      {currentTab === 'browse' && (canPost ? <WorkersScreen token={session.token} onBack={() => setTab('home')} />
        : <FindJobsScreen key={jobKind ?? 'all'} token={session.token} initialKind={jobKind} onBack={() => setTab('home')} />)}
      {canPost && requestDraft && (
        <View style={tab === 'request' ? styles.screen : styles.hidden}>
          <RequestScreen key={requestDraft.revision ?? 0} session={session} initialKind={requestDraft.kind}
            onBack={() => setTab('home')} onHome={() => {
            setRequestDraft(undefined);
            setTab('home');
          }} />
        </View>
      )}
      {tab === 'account' && <ProfileScreen session={session}
            onSave={saveAccount}
            onHome={() => setTab('home')}
            onLogout={logout} onFailure={accountFailure} />}
      <View accessibilityRole="tablist" style={styles.tabs}>
        {tabs.filter(({ id }) => id !== 'request' || canPost).map(({ id, label }) => (
          <Pressable key={id} accessibilityRole="tab" accessibilityState={{ selected: currentTab === id }}
            onPress={() => {
              if (currentTab === id) return;
              if (id === 'request') openRequest();
              else if (id === 'browse' && !canPost) openJobs();
              else setTab(id);
            }} style={[styles.tab, currentTab === id && styles.selected]}>
            <Text style={[styles.tabText, currentTab === id && styles.selectedText]}>
              {id === 'browse' && !canPost ? 'Tìm việc' : label}
            </Text>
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
  screen: { flex: 1 },
  hidden: { display: 'none' },
  tabs: { flexDirection: 'row', backgroundColor: colors.white, borderTopWidth: 1,
    borderTopColor: colors.border, gap: 4, paddingHorizontal: 8, paddingVertical: 8 },
  tab: { flex: 1, borderRadius: 12, alignItems: 'center', justifyContent: 'center', minHeight: 46 },
  selected: { backgroundColor: colors.mint },
  tabText: { fontSize: 14, textAlign: 'center', fontWeight: '600', color: colors.muted },
  selectedText: { color: colors.deep, fontWeight: '800' },
});
