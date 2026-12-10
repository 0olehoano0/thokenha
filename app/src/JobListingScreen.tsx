import { useEffect, useState } from 'react';
import { ActivityIndicator, Image, Modal, Pressable, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { api, apiUrl, imageDataUrl } from './api';
import { formatApiDate } from './dates';
import { JobAgreement, type AgreementJob } from './JobAgreement';
import { Button, colors, layout, Notice, Page } from './ui';

type Listing = AgreementJob & {
  id: number; title: string; area: string | null; category: string | null; status: string;
  created_at?: string | null; moderation_status?: string; description?: string;
  preferred_from?: string | null; preferred_to?: string | null; desired_start?: string | null;
  square_meters?: string | number | null; budget?: number | null;
  address?: string; contact_phone?: string; photos?: { id: number }[];
  expires_at?: string | null;
};

const statuses: Record<string, string> = {
  awaiting_classification: 'Chờ phân loại', awaiting_offer: 'Đang tìm thợ', awaiting_survey: 'Chờ khảo sát',
  survey_booked: 'Đã hẹn khảo sát', quotes_received: 'Đã nhận báo giá', awaiting_confirmation: 'Chờ xác nhận lịch',
  booked: 'Đã đặt lịch', team_selected: 'Đã chọn đội thợ', in_progress: 'Đang làm',
  awaiting_customer: 'Chờ khách xác nhận', completed: 'Hoàn thành', cancelled: 'Đã hủy', expired: 'Hết hạn',
};

export function JobListingScreen({ id, token, onBack, backLabel = 'Về trang chủ', onCreate }: {
  id: number; token: string; onBack: () => void; backLabel?: string; onCreate: () => void;
}) {
  const [job, setJob] = useState<Listing>();
  const [error, setError] = useState('');
  const [attempt, setAttempt] = useState(0);
  useEffect(() => {
    let current = true;
    api<Listing>(`requests/${id}?view=listing`, { token }).then((data) => {
      if (current) setJob(data);
    }).catch((failure: Error) => {
      if (current) { setJob(undefined); setError(failure.message); }
    });
    return () => { current = false; };
  }, [id, token, attempt]);

  const window = [formatApiDate(job?.preferred_from, 'time'), formatApiDate(job?.preferred_to, 'time')].filter(Boolean);
  const posted = formatApiDate(job?.created_at);
  const start = formatApiDate(job?.desired_start);
  function refresh() {
    setError('');
    setAttempt((value) => value + 1);
  }

  return (
    <Page>
      <Button secondary label={backLabel} onPress={onBack} />
      {!job && !error && <ActivityIndicator color={colors.green} />}
      {!!error && <>
        <Notice error>{error}</Notice>
        <Button secondary label="Thử lại" onPress={refresh} />
      </>}
      {job && <>
        <View style={layout.card}>
          <Text accessibilityRole="header" style={layout.title}>{job.title}</Text>
          <Text style={styles.status}>{job.status === 'expired' ? 'Hết hạn'
            : job.moderation_status === 'pending' ? 'Chờ duyệt' : statuses[job.status] ?? 'Đang cập nhật'}</Text>
          <ListingField label="Hạng mục" value={job.category} />
          <ListingField label="Khu vực" value={job.area} />
          <ListingField label="Ngày đăng" value={posted} />
          <ListingField label="Hạn tìm thợ" value={formatApiDate(job.expires_at, 'time')} />
          <ListingField label="Thời gian mong muốn" value={window.join(' – ')} />
          <ListingField label="Ngày dự kiến bắt đầu" value={start} />
          <ListingField label="Địa chỉ cụ thể" value={job.address ?? '***'} />
          <ListingField label="Số điện thoại liên hệ" value={job.contact_phone ?? '***'} />
          {job.status !== 'expired' && (job.address === '***' || !job.address) && (
            <Text style={layout.text}>Chỉ thợ được chọn mới xem được thông tin liên hệ sau khi hai bên đồng ý.</Text>
          )}
          <ListingField label="Diện tích" value={job.square_meters == null ? '' : `${job.square_meters} m²`} />
          <ListingField label="Ngân sách dự kiến" value={job.budget == null ? '' : `${Number(job.budget).toLocaleString('vi-VN')} ₫`} />
        </View>
        {job.description ? <View style={layout.card}>
          <Text accessibilityRole="header" style={layout.heading}>Mô tả công việc</Text>
          <Text selectable style={layout.text}>{job.description}</Text>
          {!!job.photos?.length && <JobPhotos key={id} id={id} token={token} photos={job.photos} />}
        </View> : <Notice>Chủ tin và thợ có quyền xem có thể mở mô tả và ảnh hiện trạng.</Notice>}
        {job.status === 'expired' ? <>
          <Notice>Tin tìm thợ đã hết hạn sau 5 ngày. Hãy đăng tin mới nếu bạn vẫn cần thợ.</Notice>
          {job.is_owner && <Button label="Đăng tin mới" onPress={onCreate} />}
        </> : (job.is_owner || job.can_propose || !!job.appointment) && <>
          <JobAgreement job={job} token={token} refresh={refresh} />
          <Button secondary label="Cập nhật trạng thái" onPress={refresh} />
        </>}
      </>}
    </Page>
  );
}

function ListingField({ label, value }: { label: string; value?: string | null }) {
  return value ? <View style={styles.field}>
    <Text style={styles.fieldLabel}>{label}</Text>
    <Text selectable style={layout.text}>{value}</Text>
  </View> : null;
}

function JobPhotos({ id, token, photos }: { id: number; token: string; photos: { id: number }[] }) {
  const [index, setIndex] = useState(0);
  const [previewOpen, setPreviewOpen] = useState(false);
  const [result, setResult] = useState<{ id: number; uri?: string }>();
  const photoId = photos[index]?.id;
  useEffect(() => {
    if (photoId === undefined) return;
    const controller = new AbortController();
    fetch(`${apiUrl}/requests/${id}/photos/${photoId}`, {
      headers: { Authorization: `Bearer ${token}` }, signal: controller.signal,
    }).then((response) => {
      if (!response.ok || !response.headers.get('content-type')?.startsWith('image/')) throw new Error();
      return response.blob();
    }).then(imageDataUrl).then((uri) => {
      if (!controller.signal.aborted) setResult({ id: photoId, uri });
    }).catch(() => {
      if (!controller.signal.aborted) setResult({ id: photoId });
    });
    return () => controller.abort();
  }, [id, token, photoId]);

  const current = result?.id === photoId ? result : undefined;
  const label = `Ảnh hiện trạng ${index + 1}`;
  const closePreview = () => setPreviewOpen(false);
  const navigation = photos.length > 1 && <View style={styles.photoNav}>
    <Button secondary label="Ảnh trước" disabled={index === 0} onPress={() => setIndex(index - 1)} />
    <Text style={[layout.text, previewOpen && styles.previewText]}>{index + 1}/{photos.length}</Text>
    <Button secondary label="Ảnh sau" disabled={index + 1 >= photos.length} onPress={() => setIndex(index + 1)} />
  </View>;
  return (
    <View style={layout.compact}>
      <Text style={layout.heading}>Ảnh hiện trạng</Text>
      {!current ? <ActivityIndicator color={colors.green} /> : current.uri
        ? <Pressable accessibilityRole="button" accessibilityLabel={`Phóng to ${label}`} onPress={() => setPreviewOpen(true)}>
          <Image accessible={false} source={{ uri: current.uri }} resizeMode="contain" style={styles.photo} />
        </Pressable>
        : <Notice error>Chưa tải được ảnh này.</Notice>}
      {!previewOpen && navigation}
      {previewOpen && <Modal visible animationType="fade" onRequestClose={closePreview}>
        <SafeAreaView style={styles.preview}>
          <View style={styles.photoNav}>
            <Text accessibilityRole="header" style={[layout.heading, styles.previewText]}>{label}</Text>
            <Button secondary label="Đóng" onPress={closePreview} />
          </View>
          <View style={styles.previewBody}>
            {!current ? <ActivityIndicator color={colors.white} /> : current.uri
              ? <Image accessibilityLabel={label} source={{ uri: current.uri }} resizeMode="contain" style={styles.previewImage} />
              : <Notice error>Chưa tải được ảnh này.</Notice>}
          </View>
          {navigation}
        </SafeAreaView>
      </Modal>}
    </View>
  );
}

const styles = StyleSheet.create({
  status: { alignSelf: 'flex-start', backgroundColor: colors.mint, color: colors.deep, paddingHorizontal: 10,
    paddingVertical: 6, borderRadius: 10, fontWeight: '700' },
  field: { gap: 3 },
  fieldLabel: { fontSize: 13, fontWeight: '700', color: colors.ink },
  photo: { width: '100%', height: 220, borderRadius: 12, backgroundColor: colors.paper },
  photoNav: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 6 },
  preview: { flex: 1, backgroundColor: '#101412', paddingHorizontal: 12, paddingVertical: 8, gap: 8 },
  previewBody: { flex: 1, alignItems: 'center', justifyContent: 'center' },
  previewImage: { width: '100%', height: '100%' },
  previewText: { color: colors.white },
});
