import { useEffect, useState } from 'react';
import { ActivityIndicator, Image, ImageBackground, Pressable, ScrollView, StyleSheet, Text, useWindowDimensions, View } from 'react-native';
import { api, apiUrl, avatarSource, type News, type Session } from './api';
import { serviceKinds, type ServiceKind } from './catalog';
import { HomeMarketplace } from './HomeMarketplace';
import { JobListingScreen } from './JobListingScreen';
import { MyJobsScreen } from './MyJobsScreen';
import { Avatar, Brand, Button, colors, layout, Notice, Page } from './ui';
import { WorkerProfile, type Worker } from './WorkersScreen';

const banners = [
  { title: 'Sửa chữa tại nhà', detail: 'Sửa điện, sửa nước và các sự cố trong nhà.', action: 'Đăng tin sửa chữa',
    image: require('../assets/hero-repair.png') },
  { title: 'Tìm thợ quanh bạn', detail: 'Xem chuyên môn và khu vực của thợ đã được duyệt.', action: 'Xem danh sách thợ',
    image: require('../assets/hero-installation.png') },
];

export function HomeScreen({ session, openAccount, openRequest, openWorkers }: {
  session: Session; openAccount: () => void; openRequest: (kind?: ServiceKind | 'unsure', fresh?: boolean) => void; openWorkers: () => void;
}) {
  const [news, setNews] = useState<News[]>();
  const [article, setArticle] = useState<News & { body: string }>();
  const [worker, setWorker] = useState<Worker>();
  const [job, setJob] = useState<number>();
  const [mine, setMine] = useState(false);
  const [opening, setOpening] = useState(false);
  const [error, setError] = useState('');
  const [attempt, setAttempt] = useState(0);
  const canPost = session.user.active_role === 'customer';
  const bannerWidth = Math.max(220, Math.min(396, useWindowDimensions().width - 76));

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

  if (worker) {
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
      <Page>
        <Button secondary label="Về trang chủ" onPress={() => setArticle(undefined)} />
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
      <View style={layout.compact}>
        <Text style={layout.text}>Xin chào, {session.user.name}</Text>
        <Text accessibilityRole="header" style={layout.title}>Bạn cần thợ làm gì?</Text>
      </View>
      <View style={styles.actions}>
        {canPost && <Pressable accessibilityRole="button" accessibilityLabel="Đăng tin tìm thợ" onPress={() => openRequest()}
          style={styles.primaryAction}>
          <Text style={styles.primaryTitle}>Đăng tin tìm thợ</Text>
          <Text style={styles.primarySub}>Mô tả việc cần sửa</Text>
        </Pressable>}
        <Pressable accessibilityRole="button" accessibilityLabel="Tìm thợ" onPress={openWorkers} style={styles.browseAction}>
          <Text style={styles.actionTitle}>Tìm thợ</Text>
          <Text style={layout.text}>Xem thợ theo khu vực</Text>
        </Pressable>
      </View>
      <Pressable accessibilityRole="button" onPress={() => setMine(true)}>
        <Text style={layout.link}>{canPost ? 'Tin của tôi' : 'Việc của tôi'}</Text>
      </Pressable>
      <ScrollView horizontal showsHorizontalScrollIndicator={false} snapToInterval={bannerWidth + 12}
        decelerationRate="fast" contentContainerStyle={styles.banners}>
        {banners.map((banner, index) => (
          <Pressable key={banner.title} accessibilityRole="button"
            accessibilityLabel={`${banner.title}, ${index === 0 && !canPost ? 'Tìm thợ' : banner.action}`}
            onPress={() => index === 0 && canPost ? openRequest('repair') : openWorkers()}>
            <ImageBackground source={banner.image} resizeMode="cover" style={[styles.banner, { width: bannerWidth }]}>
              <View style={styles.bannerShade}>
                <View style={styles.bannerText}>
                  <Text style={styles.bannerTitle}>{banner.title}</Text>
                  <Text style={styles.bannerDetail}>{banner.detail}</Text>
                  <Text style={styles.bannerAction}>{index === 0 && !canPost ? 'Tìm thợ' : banner.action} →</Text>
                </View>
              </View>
            </ImageBackground>
          </Pressable>
        ))}
      </ScrollView>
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
      <HomeMarketplace token={session.token} openWorkers={openWorkers} selectWorker={setWorker} selectJob={setJob} />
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
  actions: { flexDirection: 'row', gap: 10 },
  primaryAction: { flex: 1, backgroundColor: colors.green, borderRadius: 17, padding: 14, gap: 3, justifyContent: 'center' },
  browseAction: { flex: 1, backgroundColor: colors.mint, borderRadius: 17, padding: 14, gap: 3, justifyContent: 'center' },
  primaryTitle: { color: colors.white, fontSize: 16, fontWeight: '800' },
  primarySub: { color: '#E8F5ED', fontSize: 14, lineHeight: 20 },
  actionTitle: { color: colors.deep, fontSize: 16, fontWeight: '800' },
  banners: { gap: 12 },
  banner: { borderRadius: 20, overflow: 'hidden', backgroundColor: colors.deep, minHeight: 174 },
  bannerShade: { flex: 1, padding: 16, justifyContent: 'center', backgroundColor: 'rgba(7, 36, 27, 0.47)' },
  bannerText: { width: '68%', gap: 6 },
  bannerTitle: { color: colors.white, fontWeight: '800', fontSize: 22, lineHeight: 27 },
  bannerDetail: { color: colors.white, fontSize: 14, lineHeight: 20 },
  bannerAction: { color: '#D9FFD9', fontSize: 14, fontWeight: '800', paddingTop: 4 },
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
