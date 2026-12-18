import { useEffect, useState } from 'react';
import { launchImageLibraryAsync } from 'expo-image-picker';
import { ActivityIndicator, Image, Pressable, StyleSheet, Text, View } from 'react-native';
import { api, ApiError, fileForm, type Session } from './api';
import { serviceKinds, thanhHoaCode, useCatalog, type ServiceKind } from './catalog';
import { resizePhoto } from './photos';
import { SelectField } from './SelectField';
import { Button, colors, Field, layout, Notice, Page } from './ui';

const unsure = 'unsure';
const labels = {
  category_id: 'Hạng mục', area_id: 'Phường / Xã', title: 'Tiêu đề', description: 'Mô tả hiện trạng',
  address: 'Địa chỉ cụ thể', contact_phone: 'Số điện thoại liên hệ', photos: 'Ảnh hiện trạng',
};
type RequestField = keyof typeof labels;
type FieldErrors = Partial<Record<RequestField, string>>;

export function RequestScreen({ session, initialKind, onHome, onBack }: {
  session: Session; initialKind?: ServiceKind | 'unsure'; onHome: () => void; onBack: () => void;
}) {
  const [province, setProvince] = useState(thanhHoaCode);
  const [area, setArea] = useState('');
  const [category, setCategory] = useState(initialKind === unsure ? unsure : '');
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [address, setAddress] = useState('');
  const [phone, setPhone] = useState(session.user.phone ?? '');
  const [photos, setPhotos] = useState<string[]>([]);
  const [error, setError] = useState('');
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});
  const [busy, setBusy] = useState(false);
  const [choosing, setChoosing] = useState(false);
  const [posted, setPosted] = useState<{ id: number; title: string }>();
  const catalog = useCatalog(province);
  const selected = catalog.categories.find(({ id }) => String(id) === category);
  const categories = [...catalog.categories].sort((a, b) => Number(b.kind === initialKind) - Number(a.kind === initialKind));
  const needsPhoto = category === unsure || selected?.kind === 'renovation';
  const unavailableKind = serviceKinds.find(({ id }) => id === initialKind && !categories.some((entry) => entry.kind === id));
  const locked = busy || choosing;

  useEffect(() => {
    if (initialKind === unsure) setCategory(unsure);
  }, [initialKind]);

  function change(field: RequestField, update: () => void) {
    update();
    setFieldErrors((current) => ({ ...current, [field]: undefined }));
  }

  async function addPhotos() {
    setError('');
    setChoosing(true);
    try {
      const result = await launchImageLibraryAsync({
        mediaTypes: ['images'], allowsMultipleSelection: true, selectionLimit: 8 - photos.length,
      });
      if (result.canceled) return;
      const picked: string[] = [];
      for (const image of result.assets.slice(0, 8 - photos.length)) {
        picked.push(await resizePhoto(image, 1200));
      }
      change('photos', () => setPhotos((current) => [...current, ...picked]));
    } catch {
      setError('Chưa đọc được ảnh hiện trạng. Vui lòng thử chọn ảnh khác.');
    } finally {
      setChoosing(false);
    }
  }

  async function submit() {
    if (locked) return;
    const fields: Record<string, string> = {
      title: title.trim(), description: description.trim(), address: address.trim(), contact_phone: phone.trim(), area_id: area,
    };
    const missing: FieldErrors = {};
    if (!selected && category !== unsure) missing.category_id = 'Chọn một hạng mục hoặc “Chưa biết cần thợ gì”.';
    if (!catalog.areas.some(({ id }) => String(id) === area)) missing.area_id = 'Chọn phường hoặc xã thuộc tỉnh hiện tại.';
    for (const field of ['title', 'description', 'address', 'contact_phone'] as const) {
      if (!fields[field]) missing[field] = `Nhập ${labels[field].toLocaleLowerCase('vi')}.`;
    }
    if (needsPhoto && photos.length === 0) missing.photos = 'Thêm ít nhất một ảnh hiện trạng.';
    if (selected) fields.category_id = category;
    setError('');
    setFieldErrors(missing);
    if (Object.keys(missing).length > 0) return;
    setBusy(true);
    try {
      const body = photos.length ? await fileForm(fields, photos.map((uri, i) => ({ field: `photos[${i}]`, uri }))) : fields;
      setPosted(await api<{ id: number; title: string }>('requests', { method: 'POST', body, token: session.token }));
    } catch (failure) {
      if (failure instanceof ApiError && failure.fieldErrors) {
        const rejected: FieldErrors = {};
        for (const [key, messages] of Object.entries(failure.fieldErrors)) {
          const field = key.split('.')[0];
          if (Object.hasOwn(labels, field) && messages[0]) rejected[field as RequestField] = messages[0];
        }
        setFieldErrors(rejected);
        if (Object.keys(rejected).length === 0) setError(failure.message);
      } else {
        setError(failure instanceof Error ? failure.message : 'Chưa đăng được tin. Vui lòng thử lại.');
      }
    } finally {
      setBusy(false);
    }
  }

  if (posted) return (
    <Page onBack={onHome}>
      <Text accessibilityRole="header" style={layout.title}>Đã gửi tin</Text>
      <View style={layout.card}>
        <Text style={layout.heading}>{posted.title}</Text>
        <Notice>Tin đang chờ quản trị viên duyệt.</Notice>
      </View>
    </Page>
  );

  return (
    <Page onBack={onBack} backDisabled={busy || choosing}>
      <View style={layout.compact}>
        <Text accessibilityRole="header" style={layout.title}>Đăng tin tìm thợ</Text>
        <Text style={layout.text}>Mô tả công việc để thợ biết cần chuẩn bị gì.</Text>
      </View>
      <View style={layout.card}>
        <Text accessibilityRole="header" style={layout.heading}>Công việc cần làm</Text>
        <SelectField label="Hạng mục" value={category} disabled={locked || catalog.loading}
          placeholder="Chọn công việc cần làm" error={fieldErrors.category_id}
          options={[...categories.map(({ id, name }) => ({ id: String(id), name })), { id: unsure, name: 'Chưa biết cần thợ gì' }]}
          onChange={(value) => change('category_id', () => setCategory(value))} />
        {unavailableKind && !category && !catalog.loading && !catalog.error &&
          <Notice>{unavailableKind.name} chưa có hạng mục đang mở. Bạn có thể chọn “Chưa biết cần thợ gì” và gửi ảnh để được hỗ trợ.</Notice>}
        <Field label="Tiêu đề" value={title} onChangeText={(value) => change('title', () => setTitle(value))}
          error={fieldErrors.title} placeholder="Ví dụ: Rò nước dưới bồn rửa" maxLength={150} editable={!locked} />
        <Field label="Mô tả hiện trạng" value={description} onChangeText={(value) => change('description', () => setDescription(value))}
          error={fieldErrors.description} multiline
          numberOfLines={4} textAlignVertical="top" maxLength={6000} editable={!locked} />
        <Text style={layout.text}>Chỉ ghi địa chỉ và số điện thoại trong mục liên hệ. Tránh đưa các thông tin này vào mô tả hoặc ảnh.</Text>
        <Button secondary label={needsPhoto ? 'Thêm ảnh hiện trạng (bắt buộc)' : 'Thêm ảnh hiện trạng (tuỳ chọn)'}
          onPress={addPhotos} busy={choosing} disabled={busy || photos.length >= 8} />
        {!!fieldErrors.photos && <Text style={layout.fieldError}>{fieldErrors.photos}</Text>}
        {!!photos.length && <View style={styles.photos}>{photos.map((uri) => (
          <Pressable key={uri} accessibilityRole="button" accessibilityLabel="Bỏ ảnh hiện trạng" disabled={locked}
            onPress={() => setPhotos((current) => current.filter((photo) => photo !== uri))} style={styles.thumbnail}>
            <Image source={{ uri }} style={StyleSheet.absoluteFill} />
            <Text style={styles.remove}>×</Text>
          </Pressable>
        ))}</View>}
      </View>
      <View style={layout.card}>
        <Text accessibilityRole="header" style={layout.heading}>Địa điểm và liên hệ</Text>
        <SelectField label="Tỉnh / Thành phố" value={province} disabled={locked || !catalog.provinces.length}
          options={catalog.provinces.map(({ code, name }) => ({ id: code, name }))}
          onChange={(value) => {
            if (value === province) return;
            change('area_id', () => { setProvince(value); setArea(''); });
          }} />
        <SelectField label="Phường / Xã" value={area} disabled={locked || catalog.loading || !catalog.areas.length}
          placeholder="Chọn phường hoặc xã" error={fieldErrors.area_id}
          options={catalog.areas.map(({ id, name }) => ({ id: String(id), name }))}
          onChange={(value) => change('area_id', () => setArea(value))} />
        {catalog.loading && <ActivityIndicator color={colors.green} />}
        {!!catalog.error && <>
          <Notice error>{catalog.error}</Notice>
          <Button secondary label="Tải lại khu vực" onPress={catalog.retry} disabled={locked} />
        </>}
        <Field label="Địa chỉ cụ thể" value={address} onChangeText={(value) => change('address', () => setAddress(value))}
          error={fieldErrors.address} maxLength={500} editable={!locked} />
        <Field label="Số điện thoại liên hệ" value={phone} onChangeText={(value) => change('contact_phone', () => setPhone(value))}
          error={fieldErrors.contact_phone} maxLength={30}
          keyboardType="phone-pad" autoComplete="tel" editable={!locked} />
        <Text style={layout.text}>Chỉ thợ được chọn mới xem được địa chỉ và số điện thoại sau khi hai bên đồng ý.</Text>
      </View>
      {!!error && <Notice error>{error}</Notice>}
      {Object.keys(labels).some((key) => fieldErrors[key as RequestField]) &&
        <Notice error>Kiểm tra lại {Object.entries(labels).filter(([key]) => fieldErrors[key as RequestField])
          .map(([, label]) => label.toLocaleLowerCase('vi')).join(', ')}.</Notice>}
      <Button label="Gửi tin để duyệt" onPress={submit} busy={busy} disabled={choosing || catalog.loading || !!catalog.error} />
    </Page>
  );
}

const styles = StyleSheet.create({
  photos: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  thumbnail: { width: 72, height: 72, borderRadius: 10, overflow: 'hidden', alignItems: 'flex-end' },
  remove: { color: colors.white, backgroundColor: colors.deep, fontSize: 20, paddingHorizontal: 7 },
});
