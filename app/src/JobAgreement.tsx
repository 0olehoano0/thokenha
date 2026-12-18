import { useEffect, useState } from 'react';
import { ActivityIndicator, Text, View } from 'react-native';
import { api, type PageResult } from './api';
import { formatApiDate } from './dates';
import { Button, colors, Field, layout, Notice } from './ui';

type Proposal = {
  id: number; worker_name: string | null; kind: 'repair' | 'survey' | 'quote';
  scheduled_at: string | null; estimated_price: number | null; survey_fee: number | null;
  note: string | null; round: number; status: string;
};

type OwnProposal = Pick<Proposal, 'id' | 'status' | 'scheduled_at' | 'estimated_price' | 'survey_fee' | 'note'>;

export type AgreementJob = {
  id: number; kind: string | null; status: string; round?: number; is_owner?: boolean; can_propose?: boolean;
  own_proposal?: OwnProposal | null;
  appointment?: { id: number; status: string; scheduled_at: string; customer_confirmed_at: string | null; worker_confirmed_at: string | null } | null;
};

export function JobAgreement({ job, token, refresh }: { job: AgreementJob; token: string; refresh: () => void }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [formOpen, setFormOpen] = useState(false);
  const appointment = job.appointment;
  const proposal = job.own_proposal;
  const survey = job.kind === 'renovation';
  const canApply = !appointment && job.can_propose && (!proposal || proposal.status === 'pending');
  const canConfirm = appointment?.status === 'pending'
    && !(job.is_owner ? appointment.customer_confirmed_at : appointment.worker_confirmed_at);

  async function act(path: string, message: string, fields?: Record<string, string>) {
    if (busy) return false;
    setError('');
    setNotice('');
    setBusy(true);
    try {
      await api(path, { method: 'POST', token, body: fields });
      setNotice(message);
      refresh();
      return true;
    } catch (failure) {
      setError(failure instanceof Error ? failure.message : 'Chưa thực hiện được. Vui lòng thử lại.');
      return false;
    } finally {
      setBusy(false);
    }
  }

  return (
    <>
      {appointment && <View style={layout.card}>
        <Text accessibilityRole="header" style={layout.heading}>Lịch hẹn · {formatApiDate(appointment.scheduled_at, 'time')}</Text>
        <Text style={layout.text}>Khách · {appointment.customer_confirmed_at ? 'Đã xác nhận' : 'Chờ xác nhận'}</Text>
        <Text style={layout.text}>Thợ · {appointment.worker_confirmed_at ? 'Đã xác nhận' : 'Chờ xác nhận'}</Text>
        {canConfirm && <>
          <Text style={layout.text}>Khi cả hai xác nhận lịch, chỉ thợ được chọn mới xem được địa chỉ và số điện thoại của khách.</Text>
          <Button label="Xác nhận lịch" busy={busy}
            onPress={() => act(`requests/${job.id}/appointments/${appointment.id}/confirm`, 'Đã xác nhận lịch.')} />
        </>}
      </View>}
      {!appointment && job.is_owner && ['awaiting_offer', 'awaiting_survey', 'survey_booked', 'quotes_received'].includes(job.status) &&
        <CustomerProposals job={job} token={token} busy={busy} choose={(proposal) =>
          act(`requests/${job.id}/proposals/${proposal}/select`, 'Đã chọn đề nghị.')} />}
      {!appointment && proposal && !formOpen && <View style={layout.card}>
        <Text accessibilityRole="header" style={layout.heading}>Đăng ký của bạn</Text>
        <Text style={layout.text}>{proposal.status === 'pending' ? 'Đã gửi đăng ký cho khách'
          : proposal.status === 'selected' ? 'Khách đã chọn đề nghị' : 'Đề nghị đã được xử lý'}</Text>
        {!!proposal.note && <Text style={layout.text}>{proposal.note}</Text>}
      </View>}
      {canApply && (formOpen
        ? <WorkerProposal survey={survey} proposal={proposal} busy={busy} onCancel={() => { setError(''); setFormOpen(false); }}
          send={async (fields) => {
            if (await act(`requests/${job.id}/proposals`, proposal ? 'Đã cập nhật đăng ký.' : 'Đã gửi đăng ký cho khách.', fields)) {
              setFormOpen(false);
            }
          }} />
        : <Button label={proposal ? 'Cập nhật đăng ký' : survey ? 'Ứng tuyển khảo sát' : 'Ứng tuyển công việc'}
          onPress={() => { setNotice(''); setFormOpen(true); }} />)}
      {!!error && <Notice error>{error}</Notice>}
      {!!notice && <Notice>{notice}</Notice>}
    </>
  );
}

function CustomerProposals({ job, token, choose, busy }: {
  job: AgreementJob; token: string; choose: (id: number) => void; busy: boolean;
}) {
  const [items, setItems] = useState<Proposal[]>();
  const [error, setError] = useState('');
  const [attempt, setAttempt] = useState(0);
  const [selected, setSelected] = useState<number>();
  useEffect(() => {
    let current = true;
    api<PageResult<Proposal>>(`requests/${job.id}/proposals`, { token }).then(({ data }) => {
      if (current) setItems(data.filter((entry) => entry.round === job.round && entry.status === 'pending'));
    }).catch((failure: Error) => {
      if (current) setError(failure.message);
    });
    return () => { current = false; };
  }, [job.id, job.round, token, attempt]);

  return (
    <View style={layout.card}>
      <Text accessibilityRole="header" style={layout.heading}>Đề nghị của thợ</Text>
      {!items && !error && <ActivityIndicator color={colors.green} />}
      {items?.length === 0 && <Text style={layout.text}>Chưa có đề nghị đang chờ bạn chọn.</Text>}
      {!!error && <>
        <Notice error>{error}</Notice>
        <Button secondary label="Tải lại đề nghị" onPress={() => { setError(''); setAttempt((value) => value + 1); }} />
      </>}
      {items?.map((entry) => (
        <View key={entry.id} style={layout.card}>
          <Text style={layout.heading}>{entry.worker_name ?? 'Thợ đã gửi đề nghị'}</Text>
          <Text style={layout.text}>{entry.kind === 'survey' ? 'Khảo sát' : entry.kind === 'quote' ? 'Báo giá' : 'Sửa chữa'}{entry.scheduled_at ? ` · ${formatApiDate(entry.scheduled_at, 'time')}` : ''}</Text>
          {entry.estimated_price !== null && <Text style={layout.text}>Dự kiến · {Number(entry.estimated_price).toLocaleString('vi-VN')} ₫</Text>}
          {entry.survey_fee !== null && <Text style={layout.text}>Phí khảo sát · {Number(entry.survey_fee).toLocaleString('vi-VN')} ₫</Text>}
          {!!entry.note && <Text style={layout.text}>{entry.note}</Text>}
          {selected === entry.id ? <>
            <Notice>{entry.kind === 'repair'
              ? 'Chọn thợ để hai bên xác nhận lịch. Thông tin liên hệ chỉ mở sau khi cả hai xác nhận.'
              : 'Khi bạn đồng ý với đề nghị này, chỉ thợ này được xem địa chỉ và số điện thoại liên hệ.'}</Notice>
            <Button label="Đồng ý chọn thợ" busy={busy} onPress={() => choose(entry.id)} />
            <Button secondary label="Quay lại" disabled={busy} onPress={() => setSelected(undefined)} />
          </> : <Button secondary label="Chọn đề nghị" disabled={busy} onPress={() => setSelected(entry.id)} />}
        </View>
      ))}
    </View>
  );
}

function WorkerProposal({ survey, proposal, busy, send, onCancel }: {
  survey: boolean; proposal?: OwnProposal | null; busy: boolean;
  send: (fields: Record<string, string>) => void; onCancel: () => void;
}) {
  const usesSurveyFee = survey || (proposal?.survey_fee != null && proposal.estimated_price == null);
  const [date, setDate] = useState(() => appointmentInput(proposal?.scheduled_at).date);
  const [time, setTime] = useState(() => appointmentInput(proposal?.scheduled_at).time);
  const [price, setPrice] = useState(String((usesSurveyFee ? proposal?.survey_fee : proposal?.estimated_price) ?? ''));
  const [note, setNote] = useState(proposal?.note ?? '');
  const [error, setError] = useState('');

  function submit() {
    const scheduledAt = `${date.trim()}T${time.trim()}:00+07:00`;
    const timestamp = Date.parse(scheduledAt);
    if (!/^\d{4}-\d{2}-\d{2}$/.test(date.trim()) || !/^\d{2}:\d{2}$/.test(time.trim())
      || !Number.isFinite(timestamp) || timestamp <= Date.now()) {
      setError('Nhập ngày và giờ hẹn trong tương lai theo định dạng đã ghi.');
      return;
    }
    if (!/^\d+$/.test(price.trim())) {
      setError('Nhập số tiền bằng chữ số. Nhập 0 nếu miễn phí.');
      return;
    }
    if (!note.trim()) {
      setError('Viết vài lời giới thiệu với khách trước khi gửi đăng ký.');
      return;
    }
    setError('');
    send({ kind: survey ? 'survey' : 'repair', scheduled_at: scheduledAt,
      [usesSurveyFee ? 'survey_fee' : 'estimated_price']: price.trim(),
      note: note.trim() });
  }

  return (
    <View style={layout.card}>
      <Text accessibilityRole="header" style={layout.heading}>{survey ? 'Đăng ký khảo sát' : 'Đăng ký nhận việc'}</Text>
      <Field label="Lời giới thiệu với khách" placeholder="Ví dụ: Tôi có kinh nghiệm xử lý rò rỉ nước và có thể đến vào chiều mai."
        value={note} onChangeText={setNote} editable={!busy} multiline numberOfLines={4}
        textAlignVertical="top" maxLength={3000} />
      <Field label="Ngày hẹn (YYYY-MM-DD)" value={date} onChangeText={setDate} editable={!busy} />
      <Field label="Giờ hẹn (HH:mm)" value={time} onChangeText={setTime} editable={!busy} />
      <Field label={usesSurveyFee ? 'Phí khảo sát (đồng)' : 'Chi phí dự kiến (đồng)'} value={price} onChangeText={setPrice}
        keyboardType="number-pad" editable={!busy} />
      {survey && <Text style={layout.text}>Bạn đồng ý khảo sát vào giờ đề nghị nếu khách chấp nhận.</Text>}
      {!!error && <Notice error>{error}</Notice>}
      <Button label={proposal ? 'Lưu thay đổi' : 'Gửi đăng ký'} onPress={submit} busy={busy} />
      <Button secondary label="Hủy" onPress={onCancel} disabled={busy} />
    </View>
  );
}

function appointmentInput(value?: string | null) {
  if (!value) return { date: '', time: '' };
  const instant = new Date(value.includes(' ') ? value.replace(' ', 'T') + 'Z' : value);
  if (!Number.isFinite(instant.getTime())) return { date: '', time: '' };
  const parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Ho_Chi_Minh', year: 'numeric',
    month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(instant);
  const pick = (type: Intl.DateTimeFormatPartTypes) => parts.find((part) => part.type === type)?.value ?? '';
  return { date: `${pick('year')}-${pick('month')}-${pick('day')}`, time: `${pick('hour')}:${pick('minute')}` };
}
