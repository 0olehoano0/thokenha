import { useEffect, useRef, useState } from 'react';
import { File } from 'expo-file-system';
import { launchImageLibraryAsync } from 'expo-image-picker';
import { ActivityIndicator, Image, Platform, Text, View } from 'react-native';
import { api, ApiError, fileForm, type Account, type Session } from './api';
import { thanhHoaCode, useCatalog } from './catalog';
import { resizePhoto } from './photos';
import { SelectField } from './SelectField';
import { Button, colors, Field, layout, Notice, Page } from './ui';

type Profile = {
  display_name: string;
  phone: string | null;
  current_address: string | null;
  experience_years: number | null;
  province_code: string | null;
  area_ids: number[];
  category_ids: number[];
  is_team: boolean;
  bio: string | null;
  has_id_card_front: boolean;
  has_id_card_back: boolean;
  status: 'pending' | 'approved' | 'rejected';
  review_note: string | null;
};

const identityFields = [
  { field: 'id_card_front', label: 'Ảnh mặt trước CCCD', stored: 'has_id_card_front' },
  { field: 'id_card_back', label: 'Ảnh mặt sau CCCD', stored: 'has_id_card_back' },
] as const;
type IdentityField = typeof identityFields[number]['field'];
type ScreenProps = {
  session: Session;
  onBack: () => void;
  onSave: (user: Account) => void;
  onFailure: (error: unknown) => string;
};

function applicationError(error: unknown, onFailure: ScreenProps['onFailure']) {
  if (error instanceof ApiError) {
    if (error.status === 404 || error.status === 405) return 'Chưa truy cập được API hồ sơ thợ. Vui lòng tải lại màn hình và thử lại.';
    if (error.status === 413) return 'Hai ảnh vượt dung lượng máy chủ cho phép. Vui lòng chọn ảnh nhỏ hơn.';
    if (error.status >= 500) return 'Máy chủ chưa xử lý được hồ sơ thợ. Vui lòng thử lại sau.';
  }
  return onFailure(error);
}

function discardPreview(uri: string) {
  try {
    if (Platform.OS === 'web') URL.revokeObjectURL(uri);
    else new File(uri).delete();
  } catch {
    // The temporary file may have been cleared by the platform.
  }
}

export function WorkerApplicationScreen({ session, onBack, onSave, onFailure }: ScreenProps) {
  const [profile, setProfile] = useState<Profile | null>();
  const [loadError, setLoadError] = useState('');
  const [actionError, setActionError] = useState('');
  const [attempt, setAttempt] = useState(0);
  const [switching, setSwitching] = useState(false);

  useEffect(() => {
    let active = true;
    api<Profile>('me/worker-profile', { token: session.token }).then((data) => {
      if (active) setProfile(data);
    }).catch((error: unknown) => {
      if (!active) return;
      if (error instanceof ApiError && error.status === 404 && error.code === 'worker_profile_missing') {
        setProfile(null);
      } else {
        setLoadError(applicationError(error, onFailure));
      }
    });
    return () => { active = false; };
  }, [session.token, attempt, onFailure]);

  function reload() {
    setLoadError('');
    setProfile(undefined);
    setAttempt((value) => value + 1);
  }

  async function switchRole() {
    setSwitching(true);
    setActionError('');
    try {
      onSave(await api<Account>('me', { method: 'PATCH', token: session.token, body: { active_role: 'worker' } }));
      onBack();
    } catch (error) {
      setActionError(onFailure(error));
    } finally {
      setSwitching(false);
    }
  }

  return (
    <Page>
      <Text accessibilityRole="header" style={layout.title}>Đăng ký làm thợ</Text>
      {loadError ? <View style={layout.card}>
        <Notice error>{loadError}</Notice>
        <Button label="Tải lại hồ sơ" onPress={reload} />
      </View> : profile === undefined ? <ActivityIndicator accessibilityLabel="Đang tải hồ sơ" color={colors.green} />
        : profile?.status === 'pending' || profile?.status === 'approved' ? <View style={layout.card}>
          <Notice>{profile.status === 'pending'
            ? 'Hồ sơ đã gửi và đang chờ quản trị viên duyệt.'
            : 'Hồ sơ của bạn đã được duyệt.'}</Notice>
          {actionError ? <Notice error>{actionError}</Notice> : null}
          {profile.status === 'pending' ? <Button secondary label="Tải lại trạng thái" onPress={reload} />
            : <Button label="Chuyển sang vai trò thợ" busy={switching} onPress={switchRole} />}
        </View> : <WorkerApplicationForm session={session} profile={profile} onFailure={onFailure}
          onSubmitted={(data) => {
            setProfile(data);
            onSave({ ...session.user, phone: data.phone });
          }}
          onConflict={reload} />}
      <Button secondary label="Về tài khoản" disabled={switching} onPress={onBack} />
    </Page>
  );
}

function WorkerApplicationForm({ session, profile, onFailure, onSubmitted, onConflict }: {
  session: Session;
  profile: Profile | null;
  onFailure: ScreenProps['onFailure'];
  onSubmitted: (profile: Profile) => void;
  onConflict: () => void;
}) {
  const [name, setName] = useState(profile?.display_name ?? session.user.name);
  const [phone, setPhone] = useState(profile?.phone ?? session.user.phone ?? '');
  const [address, setAddress] = useState(profile?.current_address ?? '');
  const [experience, setExperience] = useState(profile?.experience_years?.toString() ?? '');
  const [province, setProvince] = useState(profile?.province_code ?? thanhHoaCode);
  const [areas, setAreas] = useState<string[]>(profile?.area_ids.map(String) ?? []);
  const [categories, setCategories] = useState<string[]>(profile?.category_ids.map(String) ?? []);
  const [team, setTeam] = useState(profile?.is_team ? '1' : '0');
  const [bio, setBio] = useState(profile?.bio ?? '');
  const [photos, setPhotos] = useState<Partial<Record<IdentityField, string>>>({});
  const previews = useRef<Partial<Record<IdentityField, string>>>({});
  const mounted = useRef(false);
  const [choosing, setChoosing] = useState<IdentityField>();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const catalog = useCatalog(province);
  const locked = busy || choosing !== undefined;
  const activeAreas = catalog.areas.filter(({ id }) => areas.includes(String(id)));
  const activeCategories = catalog.categories.filter(({ id }) => categories.includes(String(id)));
  const areaOptions = catalog.areas.filter(({ id }) => !areas.includes(String(id)));
  const categoryOptions = catalog.categories.filter(({ id }) => !categories.includes(String(id)));

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
      Object.values(previews.current).forEach(discardPreview);
      previews.current = {};
    };
  }, []);

  async function choose(field: IdentityField) {
    setChoosing(field);
    setError('');
    try {
      const result = await launchImageLibraryAsync({ mediaTypes: ['images'] });
      if (!result.canceled) {
        const uri = await resizePhoto(result.assets[0], 1800);
        if (!mounted.current) {
          discardPreview(uri);
          return;
        }
        const previous = previews.current[field];
        if (previous && previous !== uri) discardPreview(previous);
        previews.current = { ...previews.current, [field]: uri };
        setPhotos(previews.current);
      }
    } catch {
      setError('Chưa đọc được ảnh CCCD. Vui lòng chọn ảnh khác.');
    } finally {
      setChoosing(undefined);
    }
  }

  async function submit() {
    setError('');
    if (!name.trim() || !phone.trim() || !address.trim() || !activeAreas.length || !activeCategories.length) {
      setError('Vui lòng nhập tên, số điện thoại, địa chỉ hiện tại và chọn khu vực, chuyên môn.');
      return;
    }
    if (!/^\d{1,2}$/.test(experience.trim()) || Number(experience) > 80) {
      setError('Vui lòng nhập số năm kinh nghiệm từ 0 đến 80.');
      return;
    }
    if (identityFields.some(({ field, stored }) => !photos[field] && !profile?.[stored])) {
      setError('Vui lòng tải ảnh cả hai mặt CCCD.');
      return;
    }
    setBusy(true);
    try {
      const fields: Record<string, string> = {
        display_name: name.trim(), phone: phone.trim(), current_address: address.trim(),
        experience_years: String(Number(experience)), province_code: province, is_team: team, bio: bio.trim(),
      };
      activeAreas.forEach(({ id }, index) => { fields[`area_ids[${index}]`] = String(id); });
      activeCategories.forEach(({ id }, index) => { fields[`category_ids[${index}]`] = String(id); });
      const files = Object.entries(photos).map(([field, uri]) => ({ field, uri }));
      const body = await fileForm(fields, files);
      onSubmitted(await api<Profile>('me/worker-profile', { method: 'POST', token: session.token, body }));
    } catch (failure) {
      if (failure instanceof ApiError && failure.status === 409) onConflict();
      else setError(applicationError(failure, onFailure));
    } finally {
      setBusy(false);
    }
  }

  return (
    <View style={layout.stack}>
      {profile?.status === 'rejected' && <Notice error>Hồ sơ cần bổ sung. {profile.review_note}</Notice>}
      <View style={layout.card}>
        <Text style={layout.heading}>Thông tin nhận việc</Text>
        <Field label="Tên thợ hoặc đội thợ" value={name} onChangeText={setName} maxLength={120} editable={!locked} />
        <SelectField label="Loại hồ sơ" value={team} options={[
          { id: '0', name: 'Thợ cá nhân' }, { id: '1', name: 'Đội thợ' },
        ]} onChange={setTeam} disabled={locked} />
        <Field label="Số năm kinh nghiệm" value={experience} onChangeText={setExperience} keyboardType="number-pad"
          maxLength={2} editable={!locked} />
        <SelectField label="Tỉnh / Thành phố hoạt động" value={province} disabled={locked || !catalog.provinces.length}
          options={catalog.provinces.map(({ code, name: label }) => ({ id: code, name: label }))}
          onChange={(value) => { if (value !== province) { setProvince(value); setAreas([]); } }} />
        <SelectField label="Phường / Xã nhận việc" value="" placeholder="Thêm phường hoặc xã"
          disabled={locked || catalog.loading || !areaOptions.length || activeAreas.length >= 30}
          options={areaOptions.map(({ id, name: label }) => ({ id: String(id), name: label }))}
          onChange={(id) => setAreas((current) => [...current, id])} />
        {activeAreas.map(({ id, name: label }) => <Button key={id} secondary label={`Bỏ ${label}`} disabled={locked}
          onPress={() => setAreas((current) => current.filter((value) => value !== String(id)))} />)}
        <SelectField label="Chuyên môn" value="" placeholder="Thêm chuyên môn"
          disabled={locked || !categoryOptions.length || activeCategories.length >= 40}
          options={categoryOptions.map(({ id, name: label }) => ({ id: String(id), name: label }))}
          onChange={(id) => setCategories((current) => [...current, id])} />
        {activeCategories.map(({ id, name: label }) => <Button key={id} secondary label={`Bỏ ${label}`} disabled={locked}
          onPress={() => setCategories((current) => current.filter((value) => value !== String(id)))} />)}
        {catalog.error && <><Notice error>{catalog.error}</Notice><Button secondary label="Tải lại danh mục" onPress={catalog.retry} /></>}
        <Field label="Giới thiệu (tùy chọn)" value={bio} onChangeText={setBio} maxLength={3000} editable={!locked} multiline />
      </View>
      <View style={layout.card}>
        <Text style={layout.heading}>Xác minh hồ sơ</Text>
        <Text style={layout.text}>Địa chỉ hiện tại và ảnh CCCD chỉ dành cho bạn và quản trị viên duyệt hồ sơ.</Text>
        <Field label="Số điện thoại liên hệ" value={phone} onChangeText={setPhone} keyboardType="phone-pad"
          autoComplete="tel" maxLength={30} editable={!locked} />
        <Field label="Địa chỉ hiện tại" value={address} onChangeText={setAddress} maxLength={500} editable={!locked}
          placeholder="Số nhà, tên đường, phường/xã, tỉnh/thành phố" multiline />
        {identityFields.map(({ field, label, stored }) => <View key={field} style={layout.compact}>
          <Text style={layout.text}>{label}</Text>
          {photos[field] ? <Image source={{ uri: photos[field] }} accessibilityLabel={label}
            resizeMode="contain" style={{ width: '100%', height: 140 }} />
            : profile?.[stored] && <Text style={layout.text}>Đã có ảnh trong hồ sơ</Text>}
          <Button secondary label={`${photos[field] || profile?.[stored] ? 'Đổi' : 'Chọn'} ${label.toLowerCase()}`}
            disabled={locked} busy={choosing === field} onPress={() => choose(field)} />
        </View>)}
        {error ? <Notice error>{error}</Notice> : null}
        <Button label="Gửi hồ sơ để duyệt" busy={busy} disabled={!!choosing || catalog.loading || !!catalog.error}
          onPress={submit} />
      </View>
    </View>
  );
}
