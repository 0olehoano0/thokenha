import { useState } from 'react';
import { Platform, Pressable, Text, View } from 'react-native';
import { api, avatarPayload, type Session } from './api';
import { AvatarPicker, Brand, Button, Field, layout, Notice, Page } from './ui';
import { WelcomeHero } from './WelcomeHero';

type Mode = 'login' | 'register' | 'activate';

export function AuthScreen({ onLogin, welcomeImage }: { onLogin: (session: Session) => Promise<void>; welcomeImage?: string }) {
  const [mode, setMode] = useState<Mode>('login');
  const [name, setName] = useState('');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [avatar, setAvatar] = useState<string>();
  const [choosing, setChoosing] = useState(false);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState('');
  const [error, setError] = useState('');
  const registering = mode === 'register';
  const locked = busy || choosing;

  function go(next: Mode) {
    setError('');
    setNotice('');
    setPassword('');
    setConfirmation('');
    setMode(next);
  }

  async function submit() {
    if (locked) return;
    setError('');
    setNotice('');
    const address = email.trim();
    if (!address || (mode !== 'activate' && !password) || (registering && !name.trim())) {
      setError('Vui lòng điền các trường bắt buộc.');
      return;
    }
    if (registering && (password.length < 8 || password !== confirmation)) {
      setError(password.length < 8 ? 'Mật khẩu cần ít nhất 8 ký tự.' : 'Mật khẩu nhập lại chưa khớp.');
      return;
    }

    setBusy(true);
    try {
      if (mode === 'activate') {
        const result = await api<{ message: string }>('auth/activation/resend', { method: 'POST', body: { email: address } });
        setNotice(result.message);
      } else if (registering) {
        const fields = { name: name.trim(), phone: phone.trim(), email: address, password, password_confirmation: confirmation };
        await api('auth/register', { method: 'POST', body: { ...fields, ...(avatar ? await avatarPayload(avatar) : {}) } });
        setAvatar(undefined);
        setName('');
        setPhone('');
        go('activate');
        setNotice('Đã tạo tài khoản. Hãy mở liên kết kích hoạt trong email rồi quay lại đăng nhập.');
      } else {
        const session = await api<Session>('auth/login', {
          method: 'POST', body: { email: address, password, device_name: Platform.select({ ios: 'iOS', android: 'Android', default: 'Web' })! },
        });
        await onLogin(session);
      }
    } catch (failure) {
      setError(failure instanceof Error ? failure.message : 'Vui lòng thử lại.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <Page>
      <Brand />
      {mode === 'login' && <WelcomeHero image={welcomeImage} compact title="Thợ gần nhà, việc khó có người lo" />}
      <View style={layout.compact}>
        <Text accessibilityRole="header" style={layout.title}>
          {registering ? 'Tạo tài khoản' : mode === 'activate' ? 'Kích hoạt tài khoản' : 'Đăng nhập'}
        </Text>
        {registering && <Text style={layout.text}>Bạn có thể thêm ảnh đại diện sau trong phần chỉnh sửa thông tin.</Text>}
      </View>
      <View style={layout.card}>
        {registering && <>
          <AvatarPicker name={name} value={avatar} onChange={setAvatar} onBusyChange={setChoosing} disabled={busy} />
          <Field label="Họ và tên" value={name} onChangeText={setName} autoComplete="name" maxLength={120} editable={!locked} />
          <Field label="Số điện thoại (tuỳ chọn)" value={phone} onChangeText={setPhone} keyboardType="phone-pad"
            autoComplete="tel" maxLength={30} editable={!locked} />
        </>}
        <Field label="Email" value={email} onChangeText={setEmail} keyboardType="email-address"
          autoCapitalize="none" autoCorrect={false} autoComplete="email" maxLength={254} editable={!locked} />
        {mode !== 'activate' && <Field label="Mật khẩu" value={password} onChangeText={setPassword} secureTextEntry
          autoComplete={registering ? 'new-password' : 'current-password'} placeholder={registering ? 'Ít nhất 8 ký tự' : undefined} editable={!locked} />}
        {registering && <Field label="Nhập lại mật khẩu" value={confirmation} onChangeText={setConfirmation}
          secureTextEntry autoComplete="new-password" editable={!locked} />}
        {notice ? <Notice>{notice}</Notice> : null}
        {error ? <Notice error>{error}</Notice> : null}
        <Button label={registering ? 'Đăng ký' : mode === 'activate' ? 'Gửi lại email kích hoạt' : 'Đăng nhập'}
          onPress={submit} busy={busy} disabled={choosing} />
        {mode === 'login' ? <>
          <Button secondary label="Tạo tài khoản" onPress={() => go('register')} disabled={locked} />
          <Pressable accessibilityRole="button" disabled={locked} onPress={() => go('activate')}>
            <Text style={layout.link}>Gửi lại email kích hoạt</Text>
          </Pressable>
        </> : <Button secondary label="Về đăng nhập" onPress={() => go('login')} disabled={locked} />}
      </View>
    </Page>
  );
}
