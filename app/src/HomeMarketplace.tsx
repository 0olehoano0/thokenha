import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { api } from './api';
import { formatApiDate } from './dates';
import { Avatar, Button, colors, layout, Notice } from './ui';
import type { Worker } from './WorkersScreen';

type FeaturedWorker = Worker & { average_rating: number | null; review_count: number };
type LatestRequest = { id: number; title: string; area: string; category: string; created_at: string | null };

function useHomeList<T>(path: string, token: string) {
  const [items, setItems] = useState<T[]>();
  const [error, setError] = useState('');
  const [reload, setReload] = useState(0);
  useEffect(() => {
    let current = true;
    api<{ data: T[] }>(path, { token }).then(({ data }) => {
      if (current) setItems(data);
    }).catch((failure: Error) => {
      if (current) setError(failure.message);
    });
    return () => { current = false; };
  }, [path, token, reload]);
  return { items, error, retry: () => { setError(''); setReload((attempt) => attempt + 1); } };
}

export function HomeMarketplace({ token, openWorkers, selectWorker, selectJob }: {
  token: string; openWorkers: () => void; selectWorker: (worker: Worker) => void; selectJob: (id: number) => void;
}) {
  const featured = useHomeList<FeaturedWorker>('workers?featured=1', token);
  const latest = useHomeList<LatestRequest>('requests?scope=latest', token);

  return (
    <>
      <View style={layout.compact}>
        <View style={styles.sectionHead}>
          <Text accessibilityRole="header" style={layout.heading}>Thợ tiêu biểu</Text>
          <Pressable accessibilityRole="button" accessibilityLabel="Xem tất cả thợ" onPress={openWorkers}>
            <Text style={layout.link}>Xem tất cả</Text>
          </Pressable>
        </View>
        {featured.error ? <>
          <Notice error>{featured.error}</Notice>
          <Button secondary label="Tải lại thợ tiêu biểu" onPress={featured.retry} />
        </> : !featured.items ? <ActivityIndicator color={colors.green} />
          : featured.items.length === 0 ? <Notice>Chưa có hồ sơ thợ đã được duyệt.</Notice>
          : <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.workerRow}>
            {featured.items.map((worker) => (
              <Pressable key={worker.user_id} accessibilityRole="button" accessibilityLabel={`Xem hồ sơ ${worker.display_name}`}
                onPress={() => selectWorker(worker)}
                style={[layout.card, styles.workerCard]}>
                <View style={styles.workerTop}>
                  <Avatar name={worker.display_name} small />
                  {worker.average_rating !== null &&
                    <Text style={styles.rating}>★ {worker.average_rating.toLocaleString('vi-VN')}</Text>}
                </View>
                <Text numberOfLines={2} style={styles.title}>{worker.display_name}</Text>
                {worker.categories.length > 0 && <Text numberOfLines={1} style={styles.meta}>{worker.categories.join(' · ')}</Text>}
                {worker.areas.length > 0 && <Text numberOfLines={1} style={styles.meta}>{worker.areas.join(', ')}</Text>}
                <Text style={[styles.meta, worker.available && styles.available]}>
                  {worker.available ? 'Đang nhận việc' : 'Tạm ngừng nhận việc'}
                </Text>
              </Pressable>
            ))}
          </ScrollView>}
      </View>

      <View style={layout.compact}>
        <Text accessibilityRole="header" style={layout.heading}>Tin đăng mới nhất</Text>
        {latest.error ? <>
          <Notice error>{latest.error}</Notice>
          <Button secondary label="Tải lại tin đăng" onPress={latest.retry} />
        </> : !latest.items ? <ActivityIndicator color={colors.green} />
          : latest.items.length === 0 ? <Notice>Chưa có tin đang tìm thợ.</Notice>
          : latest.items.map((job) => {
            const date = formatApiDate(job.created_at, 'day');
            return (
              <Pressable key={job.id} accessibilityRole="button" accessibilityLabel={`Xem tin ${job.title}`}
                onPress={() => selectJob(job.id)} style={[layout.card, styles.jobCard]}>
                <View style={styles.jobBody}>
                  <Text style={styles.title}>{job.title}</Text>
                  <Text style={styles.meta}>{job.category} · {job.area}</Text>
                </View>
                {!!date && <Text style={styles.meta}>{date}</Text>}
                <Text style={styles.meta}>›</Text>
              </Pressable>
            );
          })}
      </View>
    </>
  );
}

const styles = StyleSheet.create({
  sectionHead: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  workerRow: { gap: 10 },
  workerCard: { width: 156, borderRadius: 15, padding: 12, gap: 5 },
  workerTop: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 5 },
  rating: { color: '#704713', fontSize: 13, fontWeight: '700' },
  title: { color: colors.ink, fontSize: 15, fontWeight: '700', lineHeight: 20 },
  meta: { color: colors.muted, fontSize: 13, lineHeight: 18 },
  available: { color: colors.deep, fontWeight: '600' },
  jobCard: { flexDirection: 'row', alignItems: 'flex-start', gap: 10, borderRadius: 15, padding: 13 },
  jobBody: { flex: 1, gap: 4 },
});
