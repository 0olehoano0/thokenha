import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, View } from 'react-native';
import { api, type PageResult } from './api';
import { useCatalog } from './catalog';
import { formatApiDate } from './dates';
import { SelectField } from './SelectField';
import { Avatar, Button, colors, layout, Notice, Page } from './ui';

export type Worker = {
  user_id: number; display_name: string; is_team: boolean; available: boolean;
  areas: string[]; categories: string[];
};
type WorkerDetail = {
  display_name: string; bio: string | null; available: boolean; is_team: boolean;
  review_count: number; average_rating: number | null; completed_count: number;
  phone: string; address: string;
};
type WorkerReview = { id: number; rating: number; comment: string | null; created_at: string | null };

function Availability({ available }: { available: boolean }) {
  return <Text style={[styles.status, available && styles.available]}>{available ? 'Đang nhận việc' : 'Tạm ngừng nhận việc'}</Text>;
}

export function WorkersScreen({ token, onBack }: { token: string; onBack: () => void }) {
  const [province, setProvince] = useState('');
  const [area, setArea] = useState('');
  const [category, setCategory] = useState('');
  const catalog = useCatalog(province);
  const [page, setPage] = useState(1);
  const [retry, setRetry] = useState(0);
  const [result, setResult] = useState<PageResult<Worker>>();
  const [error, setError] = useState('');
  const [selected, setSelected] = useState<Worker>();

  useEffect(() => {
    let current = true;
    const params = new URLSearchParams({ page: String(page) });
    if (province) params.set('province_code', province);
    if (area) params.set('area_id', area);
    if (category) params.set('category_id', category);
    api<PageResult<Worker>>(`workers?${params}`, { token }).then((data) => {
      if (current) setResult(data);
    }).catch((failure: Error) => {
      if (current) setError(failure.message);
    });
    return () => { current = false; };
  }, [token, province, area, category, page, retry]);

  function load(target: number) {
    setResult(undefined);
    setError('');
    setPage(target);
    setRetry((value) => value + 1);
  }

  if (selected) return <WorkerProfile token={token} worker={selected} onBack={() => setSelected(undefined)} />;

  return (
    <Page onBack={onBack}>
      <View style={layout.compact}>
        <Text accessibilityRole="header" style={layout.title}>Tìm thợ gần nhà</Text>
        <Text style={layout.text}>Lọc theo khu vực và công việc bạn cần làm.</Text>
      </View>
      <View style={layout.card}>
        <SelectField label="Tỉnh / Thành phố" value={province}
          options={[{ id: '', name: 'Tất cả tỉnh / thành phố' }, ...catalog.provinces.map(({ code, name }) => ({ id: code, name }))]}
          onChange={(value) => { setProvince(value); setArea(''); load(1); }} />
        {!!province && <SelectField label="Phường / Xã" value={area} disabled={catalog.loading}
          options={[{ id: '', name: 'Tất cả phường / xã' }, ...catalog.areas.map(({ id, name }) => ({ id: String(id), name }))]}
          onChange={(value) => { setArea(value); load(1); }} />}
        <SelectField label="Chuyên môn" value={category}
          options={[{ id: '', name: 'Tất cả chuyên môn' }, ...catalog.categories.map(({ id, name }) => ({ id: String(id), name }))]}
          onChange={(value) => { setCategory(value); load(1); }} />
        {!!catalog.error && <>
          <Notice error>{catalog.error}</Notice>
          <Button secondary label="Tải lại bộ lọc" onPress={catalog.retry} />
        </>}
      </View>
      {!!error && <>
        <Notice error>{error}</Notice>
        <Button secondary label="Tải lại danh sách" onPress={() => load(page)} />
      </>}
      {!result && !error && <ActivityIndicator color={colors.green} />}
      {result?.data.length === 0 && <Notice>Chưa có thợ đã được duyệt phù hợp với bộ lọc này.</Notice>}
      {result?.data.map((worker) => (
        <Pressable key={worker.user_id} accessibilityRole="button" accessibilityLabel={`Xem hồ sơ ${worker.display_name}`}
          onPress={() => setSelected(worker)} style={layout.card}>
          <View style={styles.row}>
            <Avatar name={worker.display_name} small />
            <View style={styles.worker}>
              <Text style={layout.heading}>{worker.display_name}</Text>
              {worker.categories.length > 0 && <Text numberOfLines={2} style={layout.text}>{worker.categories.join(' · ')}</Text>}
            </View>
          </View>
          {worker.areas.length > 0 && <Text numberOfLines={2} style={layout.text}>{worker.areas.join(', ')}</Text>}
          <Availability available={worker.available} />
        </Pressable>
      ))}
      {result && result.last_page > 1 && <View style={styles.pages}>
        <Button secondary disabled={page === 1} label="Trang trước" onPress={() => load(page - 1)} />
        <Text style={layout.text}>{page}/{result.last_page}</Text>
        <Button secondary disabled={page >= result.last_page} label="Trang sau" onPress={() => load(page + 1)} />
      </View>}
    </Page>
  );
}

export function WorkerProfile({ worker, token, onBack, backLabel = 'Về danh sách thợ' }: {
  worker: Worker; token: string; onBack: () => void; backLabel?: string;
}) {
  const [detail, setDetail] = useState<WorkerDetail>();
  const [error, setError] = useState('');
  const [retry, setRetry] = useState(0);
  useEffect(() => {
    let current = true;
    api<WorkerDetail>(`workers/${worker.user_id}`, { token }).then((data) => {
      if (current) setDetail(data);
    }).catch((failure: Error) => {
      if (current) setError(failure.message);
    });
    return () => { current = false; };
  }, [token, worker.user_id, retry]);

  return (
    <Page onBack={onBack} backLabel={backLabel}>
      {!detail && !error && <ActivityIndicator color={colors.green} />}
      {!!error && <>
        <Notice error>{error}</Notice>
        <Button secondary label="Thử lại" onPress={() => { setError(''); setRetry((value) => value + 1); }} />
      </>}
      {detail && <>
        <View style={layout.card}>
          <Avatar name={detail.display_name} />
          <Text accessibilityRole="header" style={layout.title}>{detail.display_name}</Text>
          <Text style={layout.text}>{detail.is_team ? 'Đội thợ' : 'Thợ cá nhân'}</Text>
          <Availability available={detail.available} />
          <View style={styles.metrics}>
            <View style={styles.metric}>
              <Text style={layout.heading}>{detail.completed_count}</Text>
              <Text style={layout.text}>Việc đã hoàn thành</Text>
            </View>
            <View style={styles.metric}>
              <Text style={layout.heading}>{detail.average_rating === null ? '—' : `★ ${detail.average_rating.toLocaleString('vi-VN')}/5`}</Text>
              <Text style={layout.text}>{detail.review_count} đánh giá</Text>
            </View>
          </View>
          {detail.bio && <Text style={layout.text}>{detail.bio}</Text>}
          {worker.categories.length > 0 && <Text style={layout.text}>Chuyên môn · {worker.categories.join(', ')}</Text>}
          {worker.areas.length > 0 && <Text style={layout.text}>Khu vực · {worker.areas.join(', ')}</Text>}
          <Text style={layout.text}>Số điện thoại · {detail.phone ?? '***'}</Text>
          <Text style={layout.text}>Địa chỉ cụ thể · {detail.address ?? '***'}</Text>
        </View>
        <WorkerReviews workerId={worker.user_id} token={token} />
      </>}
    </Page>
  );
}

function WorkerReviews({ workerId, token }: { workerId: number; token: string }) {
  const [reviews, setReviews] = useState<PageResult<WorkerReview>>();
  const [page, setPage] = useState(1);
  const [attempt, setAttempt] = useState(0);
  const [error, setError] = useState('');
  useEffect(() => {
    let current = true;
    api<PageResult<WorkerReview>>(`workers/${workerId}/reviews?page=${page}`, { token }).then((result) => {
      if (!current) return;
      setReviews((previous) => page === 1 ? result : { ...result, data: [...(previous?.data ?? []), ...result.data] });
    }).catch((failure: Error) => {
      if (current) setError(failure.message);
    });
    return () => { current = false; };
  }, [workerId, token, page, attempt]);

  return (
    <View style={layout.compact}>
      <Text accessibilityRole="header" style={layout.heading}>Đánh giá từ khách</Text>
      {reviews?.data.map((review) => (
        <View key={review.id} style={layout.card}>
          <View style={styles.reviewHeading}>
            <Text style={styles.rating}>★ {review.rating}/5</Text>
            <Text style={layout.text}>{formatApiDate(review.created_at)}</Text>
          </View>
          {!!review.comment && <Text selectable style={layout.text}>{review.comment}</Text>}
        </View>
      ))}
      {error ? <>
        <Notice error>{error}</Notice>
        <Button secondary label="Tải lại đánh giá" onPress={() => { setError(''); setAttempt((value) => value + 1); }} />
      </> : reviews?.current_page !== page ? <ActivityIndicator color={colors.green} />
        : reviews.data.length === 0 ? <Notice>Chưa có đánh giá.</Notice>
        : page < reviews.last_page && <Button secondary label="Xem thêm đánh giá" onPress={() => setPage(page + 1)} />}
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  worker: { flex: 1, gap: 2 },
  status: { alignSelf: 'flex-start', borderRadius: 10, paddingHorizontal: 10, paddingVertical: 6,
    color: colors.muted, backgroundColor: colors.paper, fontWeight: '600' },
  available: { backgroundColor: colors.mint, color: colors.deep },
  pages: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
  metrics: { flexDirection: 'row', gap: 8 },
  metric: { flex: 1, borderRadius: 12, padding: 10, gap: 3, backgroundColor: colors.paper },
  reviewHeading: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', gap: 8 },
  rating: { color: '#704713', fontSize: 15, fontWeight: '800' },
});
