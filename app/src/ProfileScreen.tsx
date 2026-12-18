import { useState } from 'react';
import { Text, View } from 'react-native';
import { api, ApiError, avatarPayload, avatarSource, type Account, type Session } from './api';
import { JobListingScreen } from './JobListingScreen';
import { MyJobsScreen } from './MyJobsScreen';
import { Avatar, AvatarPicker, Button, Field, layout, Notice, Page, WorkerBadge } from './ui';
import { WorkerApplicationScreen } from './WorkerApplicationScreen';

export function ProfileScreen({ session, onSave, onLogout, onFailure, onHome }: {
  session: Session; onSave: (user: Account) => void; onLogout: () => Promise<void>;
  onFailure: (error: unknown) => string; onHome: () => void;
}) {
  const { user, token } = session;
  const [editing, setEditing] = useState(false);
  const [workerApplication, setWorkerApplication] = useState(false);
  const [history, setHistory] = useState(false);
  const [historyJob, setHistoryJob] = useState<number>();
  const [name, setName] = useState(user.name);
  const [phone, setPhone] = useState(user.phone ?? '');
  const [avatar, setAvatar] = useState<string>();
  const [busy, setBusy] = useState<'save' | 'logout' | 'role'>();
  const [choosing, setChoosing] = useState(false);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const source = avatarSource(user, token);
  const approved = user.worker_status === 'approved';

  function edit() {
    setName(user.name);
    setPhone(user.phone ?? '');
    setAvatar(undefined);
    setError('');
    setMessage('');
    setEditing(true);
  }

  function cancelEdit() {
    setEditing(false);
    setError('');
  }

  async function save() {
    if (busy || choosing) return;
    if (!name.trim()) {
      setError('Vui lòng nhập họ và tên.');
      return;
    }
    setError('');
    setBusy('save');
    try {
      const fields = { name: name.trim(), phone: phone.trim() };
      const account = await api<Account>('me', {
        method: 'PATCH', token, body: { ...fields, ...(avatar ? await avatarPayload(avatar) : {}) },
      });
      if (avatar && (!account.avatar_url || account.avatar_url === user.avatar_url)) {
        throw new ApiError(0, 'Máy chủ chưa xác nhận ảnh đại diện mới. Vui lòng thử lưu lại.');
      }
      onSave(account);
      setEditing(false);
      setAvatar(undefined);
      setMessage('Đã lưu thông tin tài khoản.');
    } catch (failure) {
      setError(onFailure(failure));
    } finally {
      setBusy(undefined);
    }
  }

  async function logout() {
    setError('');
    setMessage('');
    setBusy('logout');
    try {
      await onLogout();
    } catch (failure) {
      setError(onFailure(failure));
    } finally {
      setBusy(undefined);
    }
  }

  async function switchRole() {
    setError('');
    setMessage('');
    setBusy('role');
    try {
      const role = user.active_role === 'worker' ? 'customer' : 'worker';
      onSave(await api<Account>('me', { method: 'PATCH', token, body: { active_role: role } }));
    } catch (failure) {
      setError(onFailure(failure));
    } finally {
      setBusy(undefined);
    }
  }

  if (history && approved) {
    return historyJob === undefined
      ? <MyJobsScreen token={token} isWorker completed onBack={() => setHistory(false)} onSelect={setHistoryJob} />
      : <JobListingScreen id={historyJob} token={token} backLabel="Về lịch sử hoàn thành việc"
        onBack={() => setHistoryJob(undefined)} />;
  }
  if (workerApplication && !approved) return <WorkerApplicationScreen session={session} onSave={onSave}
    onBack={() => setWorkerApplication(false)} onFailure={onFailure} />;

  return (
    <Page onBack={editing ? cancelEdit : onHome} backLabel={editing ? 'Về tài khoản' : undefined}
      backDisabled={!!busy || choosing}>
      <Text accessibilityRole="header" style={layout.title}>{editing ? 'Chỉnh sửa thông tin' : approved ? 'Tài khoản thợ' : 'Tài khoản'}</Text>
      <View style={layout.card}>
        {approved && <WorkerBadge />}
        {editing ? <>
          <AvatarPicker name={name} source={source} value={avatar} onChange={setAvatar}
            onBusyChange={setChoosing} disabled={!!busy} />
          <Field label="Họ và tên" value={name} onChangeText={setName} autoComplete="name" maxLength={120}
            editable={!busy && !choosing} />
          <Field label="Số điện thoại (tuỳ chọn)" value={phone} onChangeText={setPhone} autoComplete="tel"
            keyboardType="phone-pad" maxLength={30} editable={!busy && !choosing} />
        </> : <>
          <Avatar name={user.name} source={source} />
          <View style={layout.compact}>
            <Text style={layout.heading}>{user.name}</Text>
            <Text style={layout.text}>{user.email}</Text>
            <Text style={layout.text}>{user.phone || 'Chưa thêm số điện thoại'}</Text>
          </View>
        </>}
        {error ? <Notice error>{error}</Notice> : null}
        {message ? <Notice>{message}</Notice> : null}
        {editing ? <>
          <Button label="Lưu thay đổi" busy={busy === 'save'} disabled={choosing} onPress={save} />
          <Button secondary label="Hủy" disabled={!!busy || choosing} onPress={cancelEdit} />
        </> : <>
          <Button label="Chỉnh sửa thông tin" disabled={!!busy} onPress={edit} />
          {approved ? <Button secondary label={user.active_role === 'worker' ? 'Chuyển sang vai trò khách' : 'Chuyển sang vai trò thợ'}
            busy={busy === 'role'} disabled={!!busy} onPress={switchRole} />
            : <Button secondary label={user.worker_status ? 'Hồ sơ đăng ký làm thợ' : 'Đăng ký làm thợ'}
              disabled={!!busy} onPress={() => setWorkerApplication(true)} />}
          <Button secondary label="Đăng xuất" busy={busy === 'logout'} disabled={!!busy} onPress={logout} />
        </>}
      </View>
      {approved && <Button secondary label="Lịch sử hoàn thành việc" disabled={!!busy || choosing} onPress={() => setHistory(true)} />}
    </Page>
  );
}
