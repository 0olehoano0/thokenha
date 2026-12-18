import { useEffect, useState } from 'react';
import { ActivityIndicator, Image, Pressable, StyleSheet, Text, View } from 'react-native';
import { api, apiUrl, avatarSource, type News, type Session } from './api';
import { serviceKinds, type ServiceKind } from './catalog';
import { HomeMarketplace } from './HomeMarketplace';
import { JobCategories } from './JobCards';
import { JobListingScreen } from './JobListingScreen';
import { MyJobsScreen } from './MyJobsScreen';
import { Avatar, Brand, Button, colors, layout, Notice, Page, WorkerBadge } from './ui';
import { WorkerProfile, type Worker } from './WorkersScreen';
import { WelcomeHero } from './WelcomeHero';

export function HomeScreen({ session, canPost, welcomeImage, openAccount, openRequest, openWorkers, openJobs }: {
  session: Session; canPost: boolean; welcomeImage?: string; openAccount: () => void;
  openRequest: (kind?: ServiceKind | 'unsure', fresh?: boolean) => void; openWorkers: () => void;
  openJobs: (kind?: ServiceKind) => void;
}) {
  const [news, setNews] = useState<News[]>();
  const [article, setArticle] = useState<News & { body: string }>();
  const [worker, setWorker] = useState<Worker>();
  const [job, setJob] = useState<number>();
  const [latestPage, setLatestPage] = useState(1);
  const [mine, setMine] = useState(false);
  const [opening, setOpening] = useState(false);
  const [error, setError] = useState('');
  const [attempt, setAttempt] = useState(0);
  const approved = session.user.worker_status === 'approved';

  useEffect(() => {
    let current = true;
    api<{ data: News[] }>('posts').then((result) => {
      if (current) setNews(result.data);
    }).catch((failure: Error) => {
      if (current) setError(failure.message);
    });
    return () => { current = false; };
  }, [attempt]);

  async function open(post: News) {
    setError('');
    setOpening(true);
    try {
      setArticle(await api<News & { body: string }>(`posts/${encodeURIComponent(post.slug)}`));
    } catch (failure) {
      setError(failure instanceof Error ? failure.message : 'Chưa mở được bài viết.');
    } finally {
      setOpening(false);
    }
  }

  if (canPost && worker) {
    return <WorkerProfile worker={worker} token={session.token} backLabel="Về trang chủ" onBack={() => setWorker(undefined)} />;
  }
  if (job !== undefined) {
    return <JobListingScreen id={job} token={session.token} onBack={() => setJob(undefined)}
      backLabel={mine ? (canPost ? 'Về tin của tôi' : 'Về việc của tôi') : 'Về trang chủ'}
      onCreate={() => { setJob(undefined); setMine(false); openRequest(undefined, true); }} />;
  }
  if (mine) {
    return <MyJobsScreen token={session.token} isWorker={!canPost} onBack={() => setMine(false)} onSelect={setJob} />;
  }

  if (article) {
    return (
      <Page onBack={() => setArticle(undefined)}>
        <View style={layout.card}>
          <Text accessibilityRole="header" style={layout.title}>{article.title}</Text>
          <Text selectable style={layout.text}>{article.body}</Text>
        </View>
      </Page>
    );
  }

  return (
    <Page>
      <View style={styles.top}>
        <Brand />
        <Pressable accessibilityRole="button" accessibilityLabel="Mở tài khoản" onPress={openAccount}>
          <Avatar name={session.user.name} source={avatarSource(session.user, session.token)} small />
        </Pressable>
      </View>
      <View style={styles.greeting}>
        <Text style={layout.text}>Xin chào, {session.user.name}</Text>
        {approved && <WorkerBadge />}
      </View>
      <WelcomeHero image={welcomeImage} title={canPost ? 'Bạn cần thợ làm gì?' : 'Nhận việc quanh bạn'}
        action={canPost ? { label: 'Đăng tin tìm thợ', onPress: () => openRequest() }
          : { label: 'Tìm việc', onPress: () => openJobs() }} />
      <View style={styles.actions}>
        {canPost && <HomeShortcut label="Tìm thợ theo khu vực" onPress={openWorkers} />}
        <HomeShortcut label={canPost ? 'Tin của tôi' : 'Việc của tôi'} onPress={() => setMine(true)} />
      </View>
      {canPost && <View style={layout.compact}>
        <Text accessibilityRole="header" style={layout.heading}>Dịch vụ</Text>
        <View style={styles.services}>
          {serviceKinds.map((kind) => (
            <Pressable key={kind.id} accessibilityRole="button" onPress={() => openRequest(kind.id)} style={styles.service}>
              <Text style={styles.serviceText}>{kind.name}</Text>
            </Pressable>
          ))}
        </View>
        <Pressable accessibilityRole="button" onPress={() => openRequest('unsure')}>
          <Text style={layout.link}>Chưa biết cần thợ gì?</Text>
        </Pressable>
      </View>}
      {!canPost && <View style={layout.compact}>
        <Text accessibilityRole="header" style={layout.heading}>Danh mục tin đăng</Text>
        <JobCategories onSelect={openJobs} />
      </View>}
      <HomeMarketplace key={canPost ? 'customer' : 'worker'} token={session.token} isWorker={!canPost}
        page={latestPage} onPage={setLatestPage} openWorkers={openWorkers} selectWorker={setWorker} selectJob={setJob} />
      <View style={styles.newsList}>
        <Text accessibilityRole="header" style={layout.heading}>Tin tức</Text>
        {error ? <Notice error>{error}</Notice> : null}
        {!news && !error && <ActivityIndicator color={colors.green} />}
        {!news && error && <Button secondary label="Tải lại tin tức" onPress={() => { setError(''); setAttempt(attempt + 1); }} />}
        {news?.length === 0 && <Text style={layout.text}>Chưa có tin tức mới.</Text>}
        {news?.map((post) => (
          <Pressable key={post.id} accessibilityRole="button" accessibilityState={{ disabled: opening }}
            disabled={opening} onPress={() => open(post)} style={[layout.card, styles.newsCard]}>
            <NewsThumbnail post={post} />
            <View style={styles.newsText}>
              <Text numberOfLines={2} style={styles.newsTitle}>{post.title}</Text>
              {post.summary && <Text numberOfLines={2} style={styles.newsSummary}>{post.summary}</Text>}
            </View>
            <Text style={styles.newsArrow}>›</Text>
          </Pressable>
        ))}
        {opening && <ActivityIndicator color={colors.green} />}
      </View>
    </Page>
  );
}

function HomeShortcut({ label, onPress }: { label: string; onPress: () => void }) {
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={label} onPress={onPress}
      style={({ pressed }) => [styles.shortcut, pressed && styles.shortcutPressed]}>
      <Text style={styles.shortcutLabel}>{label}</Text>
      <Text accessible={false} style={styles.shortcutArrow}>›</Text>
    </Pressable>
  );
}

function NewsThumbnail({ post }: { post: News }) {
  const [failed, setFailed] = useState<string>();
  const path = `/posts/${encodeURIComponent(post.slug)}?thumbnail=1&`;
  const uri = post.thumbnail_url?.startsWith(`/api/v1${path}`) ? apiUrl + post.thumbnail_url.slice('/api/v1'.length) : undefined;
  return (
    <View style={styles.thumbnail} accessible={false}>
      {uri && failed !== uri
        ? <Image source={{ uri }} resizeMode="cover" onError={() => setFailed(uri)} style={StyleSheet.absoluteFill} />
        : <Text style={styles.thumbnailFallback}>▤</Text>}
    </View>
  );
}

const styles = StyleSheet.create({
  top: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 12 },
  greeting: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 8 },
  actions: { flexDirection: 'row', gap: 10 },
  shortcut: { flex: 1, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 6,
    minHeight: 54, backgroundColor: colors.white, borderRadius: 15, borderColor: colors.border, borderWidth: 1, padding: 12 },
  shortcutPressed: { backgroundColor: colors.mint },
  shortcutLabel: { flexShrink: 1, color: colors.deep, fontSize: 14, fontWeight: '700' },
  shortcutArrow: { color: colors.green, fontSize: 21 },
  services: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  service: { backgroundColor: colors.white, borderColor: colors.border, borderWidth: 1, borderRadius: 12,
    flexGrow: 1, minHeight: 46, paddingVertical: 10, paddingHorizontal: 10, alignItems: 'center', justifyContent: 'center' },
  serviceText: { color: colors.deep, fontWeight: '700', textAlign: 'center' },
  newsList: { gap: 9 },
  newsCard: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 9, borderRadius: 15 },
  thumbnail: { width: 86, height: 72, borderRadius: 9, overflow: 'hidden', backgroundColor: colors.mint,
    alignItems: 'center', justifyContent: 'center' },
  thumbnailFallback: { color: colors.deep, fontSize: 25 },
  newsText: { flex: 1, minWidth: 0, gap: 3 },
  newsTitle: { color: colors.ink, fontSize: 15, lineHeight: 19, fontWeight: '700' },
  newsSummary: { color: colors.muted, fontSize: 12, lineHeight: 17 },
  newsArrow: { fontSize: 20, color: colors.green },
});
