import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, Text, View } from 'react-native';
import { api, type PageResult } from './api';
import { formatApiDate } from './dates';
import { Button, colors, layout, Notice, Page } from './ui';

type Job = { id: number; title: string; status: string; moderation_status: string; expires_at?: string | null };

const labels: Record<string, string> = {
  expired: 'Hết hạn', cancelled: 'Đã hủy', completed: 'Hoàn thành',
  awaiting_classification: 'Chờ phân loại', awaiting_offer: 'Đang tìm thợ', awaiting_confirmation: 'Chờ xác nhận lịch',
  awaiting_survey: 'Chờ khảo sát', survey_booked: 'Đã hẹn khảo sát', quotes_received: 'Đã có báo giá',
  booked: 'Đã đặt lịch', team_selected: 'Đã chọn đội', in_progress: 'Đang thực hiện', awaiting_customer: 'Chờ khách xác nhận',
};

export function MyJobsScreen({ token, isWorker, onBack, onSelect }: {
  token: string; isWorker: boolean; onBack: () => void; onSelect: (id: number) => void;
}) {
  const [page, setPage] = useState(1);
  const [attempt, setAttempt] = useState(0);
  const [items, setItems] = useState<PageResult<Job>>();
  const [error, setError] = useState('');
  useEffect(() => {
    let current = true;
    api<PageResult<Job>>(`requests?scope=${isWorker ? 'worker' : 'customer'}&page=${page}`, { token })
      .then((data) => { if (current) setItems(data); })
      .catch((failure: Error) => { if (current) setError(failure.message); });
    return () => { current = false; };
  }, [token, isWorker, page, attempt]);

  return (
    <Page>
      <Button secondary label="Về trang chủ" onPress={onBack} />
      <Text accessibilityRole="header" style={layout.title}>{isWorker ? 'Việc của tôi' : 'Tin của tôi'}</Text>
      {!items && !error && <ActivityIndicator color={colors.green} />}
      {!!error && <>
        <Notice error>{error}</Notice>
        <Button secondary label="Thử lại" onPress={() => { setError(''); setAttempt((value) => value + 1); }} />
      </>}
      {items?.data.length === 0 && <Notice>{isWorker ? 'Chưa có công việc.' : 'Bạn chưa có tin đăng.'}</Notice>}
      {items?.data.map((job) => (
        <Pressable key={job.id} accessibilityRole="button" accessibilityLabel={`Xem tin ${job.title}`}
          style={layout.card} onPress={() => onSelect(job.id)}>
          <Text style={layout.heading}>{job.title}</Text>
          <Text style={layout.text}>{job.status === 'expired' ? labels.expired
            : job.moderation_status === 'pending' ? 'Chờ duyệt' : labels[job.status] ?? 'Đang cập nhật'}</Text>
          {!!job.expires_at && <Text style={layout.text}>Hạn tìm thợ · {formatApiDate(job.expires_at, 'time')}</Text>}
        </Pressable>
      ))}
      {items && items.last_page > 1 && <View style={layout.compact}>
        {page > 1 && <Button secondary label="Trang trước" onPress={() => { setItems(undefined); setPage(page - 1); }} />}
        {page < items.last_page && <Button secondary label="Trang sau" onPress={() => { setItems(undefined); setPage(page + 1); }} />}
      </View>}
    </Page>
  );
}
