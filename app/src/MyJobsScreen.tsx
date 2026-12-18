import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, Text, View } from 'react-native';
import { api, type PageResult } from './api';
import { formatApiDate } from './dates';
import { Button, colors, layout, Notice, Page } from './ui';

type Job = { id: number; title: string; status: string; moderation_status: string; expires_at?: string | null;
  completed_at?: string | null };

const labels: Record<string, string> = {
  expired: 'Hết hạn', cancelled: 'Đã hủy', completed: 'Hoàn thành',
  awaiting_classification: 'Chờ phân loại', awaiting_offer: 'Đang tìm thợ', awaiting_confirmation: 'Chờ xác nhận lịch',
  awaiting_survey: 'Chờ khảo sát', survey_booked: 'Đã hẹn khảo sát', quotes_received: 'Đã có báo giá',
  booked: 'Đã đặt lịch', team_selected: 'Đã chọn đội', in_progress: 'Đang thực hiện', awaiting_customer: 'Chờ khách xác nhận',
};

export function MyJobsScreen({ token, isWorker, completed = false, onBack, onSelect }: {
  token: string; isWorker: boolean; completed?: boolean; onBack: () => void; onSelect: (id: number) => void;
}) {
  const [page, setPage] = useState(1);
  const [attempt, setAttempt] = useState(0);
  const [items, setItems] = useState<PageResult<Job>>();
  const [error, setError] = useState('');
  const scope = completed ? 'worker_completed' : isWorker ? 'worker' : 'customer';
  useEffect(() => {
    let current = true;
    api<PageResult<Job>>(`requests?scope=${scope}&page=${page}`, { token })
      .then((data) => { if (current) setItems(data); })
      .catch((failure: Error) => { if (current) setError(failure.message); });
    return () => { current = false; };
  }, [token, scope, page, attempt]);

  function changePage(next: number) {
    setError('');
    setItems(undefined);
    setPage(next);
  }

  return (
    <Page onBack={onBack} backLabel={completed ? 'Về tài khoản' : undefined}>
      <Text accessibilityRole="header" style={layout.title}>{completed ? 'Lịch sử hoàn thành việc' : isWorker ? 'Việc của tôi' : 'Tin của tôi'}</Text>
      {!items && !error && <ActivityIndicator color={colors.green} />}
      {!!error && <>
        <Notice error>{error}</Notice>
        <Button secondary label="Thử lại" onPress={() => { setError(''); setAttempt((value) => value + 1); }} />
      </>}
      {items?.data.length === 0 && <Notice>{completed ? 'Chưa có công việc được khách xác nhận hoàn thành.'
        : isWorker ? 'Chưa có công việc.' : 'Bạn chưa có tin đăng.'}</Notice>}
      {items?.data.map((job) => (
        <Pressable key={job.id} accessibilityRole="button" accessibilityLabel={`Xem tin ${job.title}`}
          style={layout.card} onPress={() => onSelect(job.id)}>
          <Text style={layout.heading}>{job.title}</Text>
          <Text style={layout.text}>{job.status === 'expired' ? labels.expired
            : job.moderation_status === 'pending' ? 'Chờ duyệt' : labels[job.status] ?? 'Đang cập nhật'}</Text>
          {!!job.completed_at && <Text style={layout.text}>{formatApiDate(job.completed_at, 'time')}</Text>}
          {!completed && !!job.expires_at && <Text style={layout.text}>Hạn tìm thợ · {formatApiDate(job.expires_at, 'time')}</Text>}
        </Pressable>
      ))}
      {items && items.last_page > 1 && <View style={layout.compact}>
        {page > 1 && <Button secondary label="Trang trước" onPress={() => changePage(page - 1)} />}
        {page < items.last_page && <Button secondary label="Trang sau" onPress={() => changePage(page + 1)} />}
      </View>}
    </Page>
  );
}
