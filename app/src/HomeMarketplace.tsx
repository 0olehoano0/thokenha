import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { api } from './api';
import { JobCard, type JobSummary } from './JobCards';
import { Avatar, Button, colors, layout, Notice } from './ui';
import type { Worker } from './WorkersScreen';

type FeaturedWorker = Worker & { average_rating: number | null; review_count: number };

function useHomeData<T>(path: string, token: string) {
  const [result, setResult] = useState<{ path: string; attempt: number; data?: T; error?: string }>();
  const [reload, setReload] = useState(0);
  useEffect(() => {
    let current = true;
    api<T>(path, { token }).then((data) => {
      if (current) setResult({ path, attempt: reload, data });
    }).catch((failure: Error) => {
      if (current) setResult({ path, attempt: reload, error: failure.message });
    });
    return () => { current = false; };
  }, [path, token, reload]);
  const current = result?.path === path && result.attempt === reload ? result : undefined;
  return { data: current?.data, error: current?.error, retry: () => setReload((attempt) => attempt + 1) };
}

export function HomeMarketplace({ token, isWorker, page, onPage, openWorkers, selectWorker, selectJob }: {
  token: string; isWorker: boolean; openWorkers: () => void; selectWorker: (worker: Worker) => void; selectJob: (id: number) => void;
  page: number; onPage: (page: number) => void;
}) {
  const latest = useHomeData<{ data: JobSummary[]; last_page: number }>(`requests?scope=latest&page=${page}`, token);
  const items = latest.data?.data;
  const lastPage = latest.data?.last_page ?? 1;

  return (
    <>
      <View style={layout.compact}>
        <Text accessibilityRole="header" style={layout.heading}>Tin đăng mới nhất</Text>
        {latest.error ? <>
          <Notice error>{latest.error}</Notice>
          <Button secondary label="Tải lại tin đăng" onPress={latest.retry} />
        </> : !items ? <ActivityIndicator color={colors.green} />
          : items.length === 0 ? <Notice>Chưa có tin đang tìm thợ.</Notice>
          : items.map((job) => <JobCard key={job.id} job={job} onSelect={selectJob} />)}
        {(page > 1 || page < lastPage) && <View style={layout.compact}>
          {page > 1 && <Button secondary label="Trang trước" onPress={() => onPage(page - 1)} />}
          {page < lastPage && <Button secondary label="Trang sau" onPress={() => onPage(page + 1)} />}
        </View>}
      </View>
      {!isWorker && <FeaturedWorkers token={token} openWorkers={openWorkers} selectWorker={selectWorker} />}
    </>
  );
}

function FeaturedWorkers({ token, openWorkers, selectWorker }: {
  token: string; openWorkers: () => void; selectWorker: (worker: Worker) => void;
}) {
  const featured = useHomeData<{ data: FeaturedWorker[] }>('workers?featured=1', token);
  const items = featured.data?.data;
  return (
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
        </> : !items ? <ActivityIndicator color={colors.green} />
          : items.length === 0 ? <Notice>Chưa có hồ sơ thợ đã được duyệt.</Notice>
          : <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.workerRow}>
            {items.map((worker) => (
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
});
