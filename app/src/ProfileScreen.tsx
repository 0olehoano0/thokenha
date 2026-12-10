import { useState } from 'react';
import { Text, View } from 'react-native';
import { api, ApiError, avatarPayload, avatarSource, type Account, type Session } from './api';
import { Avatar, AvatarPicker, Button, Field, layout, Notice, Page } from './ui';
import { WorkerApplicationScreen } from './WorkerApplicationScreen';

export function ProfileScreen({ session, onSave, onLogout, onFailure }: {
  session: Session; onSave: (user: Account) => void; onLogout: () => Promise<void>;
  onFailure: (error: unknown) => string;
}) {
  const { user, token } = session;
  const [editing, setEditing] = useState(false);
  const [workerApplication, setWorkerApplication] = useState(false);
  const [name, setName] = useState(user.name);
  const [phone, setPhone] = useState(user.phone ?? '');
  const [avatar, setAvatar] = useState<string>();
  const [busy, setBusy] = useState<'save' | 'logout' | 'role'>();
  const [choosing, setChoosing] = useState(false);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');
  const source = avatarSource(user, token);

  function edit() {
    setName(user.name);
    setPhone(user.phone ?? '');
    setAvatar(undefined);
    setError('');
    setMessage('');
    setEditing(true);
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

  async function switchToCustomer() {
    setError('');
    setMessage('');
    setBusy('role');
    try {
      onSave(await api<Account>('me', { method: 'PATCH', token, body: { active_role: 'customer' } }));
    } catch (failure) {
      setError(onFailure(failure));
    } finally {
      setBusy(undefined);
    }
  }

  if (workerApplication) return <WorkerApplicationScreen session={session} onSave={onSave}
    onBack={() => setWorkerApplication(false)} onFailure={onFailure} />;

  return (
    <Page>
      <Text accessibilityRole="header" style={layout.title}>{editing ? 'Chỉnh sửa thông tin' : 'Tài khoản'}</Text>
      <View style={layout.card}>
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
          <Button secondary label="Hủy" disabled={!!busy || choosing} onPress={() => { setEditing(false); setError(''); }} />
        </> : <>
          <Button label="Chỉnh sửa thông tin" disabled={!!busy} onPress={edit} />
          {user.active_role === 'customer' ? <Button secondary label="Đăng ký làm thợ" disabled={!!busy}
            onPress={() => setWorkerApplication(true)} />
            : <Button secondary label="Chuyển sang vai trò khách" busy={busy === 'role'} disabled={!!busy}
              onPress={switchToCustomer} />}
          <Button secondary label="Đăng xuất" busy={busy === 'logout'} disabled={!!busy} onPress={logout} />
        </>}
      </View>
    </Page>
  );
}
