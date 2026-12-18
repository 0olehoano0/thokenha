import { useEffect, useState, type ReactNode } from 'react';
import { launchImageLibraryAsync } from 'expo-image-picker';
import {
  ActivityIndicator, Image, KeyboardAvoidingView, Platform, Pressable, ScrollView,
  StyleSheet, Text, TextInput, View, type ImageURISource, type TextInputProps,
} from 'react-native';
import { resizePhoto } from './photos';

export const colors = {
  green: '#147A48', deep: '#0C5133', mint: '#E8F5ED', paper: '#F3F7F3',
  white: '#FFFFFF', ink: '#182D23', muted: '#496357', border: '#D8E5DD',
  error: '#9A2530', blush: '#FCECEE',
};

export function Page({ children, onBack, backLabel = 'Về trang chủ', backDisabled }: {
  children: ReactNode; onBack?: () => void; backLabel?: string; backDisabled?: boolean;
}) {
  return (
    <KeyboardAvoidingView style={styles.fill} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      {onBack && <View style={styles.header}>
        <View style={styles.headerRow}>
          <Pressable accessibilityRole="button" accessibilityLabel={backLabel} accessibilityState={{ disabled: !!backDisabled }}
            onPress={onBack} disabled={backDisabled}
            style={({ pressed }) => [styles.backButton, pressed && styles.backPressed, backDisabled && styles.dim]}>
            <View accessible={false} style={styles.backChevron} />
          </Pressable>
          <Brand compact />
          <View pointerEvents="none" style={styles.headerSpacer} />
        </View>
      </View>}
      <ScrollView contentContainerStyle={styles.scroll} keyboardShouldPersistTaps="handled">
        <View style={styles.page}>{children}</View>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}

export function Brand({ compact = false }: { compact?: boolean }) {
  return (
    <View style={[styles.brand, compact && styles.headerBrand]}>
      <Image accessible={false} source={require('../assets/icon.png')} style={compact ? styles.headerIcon : styles.brandIcon} />
      <Text numberOfLines={compact ? 1 : undefined} style={[styles.wordmark, compact && styles.headerWordmark]}>Thợ Kề Nhà</Text>
    </View>
  );
}

export function WorkerBadge() {
  return <Text style={styles.workerBadge}>Thợ đã được duyệt</Text>;
}

export function Button({ label, onPress, disabled, secondary, busy }: {
  label: string; onPress: () => void; disabled?: boolean; secondary?: boolean; busy?: boolean;
}) {
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={label}
      accessibilityState={{ disabled: !!disabled || !!busy, busy: !!busy }}
      disabled={disabled || busy} onPress={onPress}
      style={({ pressed }) => [styles.button, secondary && styles.secondary, (pressed || disabled) && styles.dim]}>
      {busy && <ActivityIndicator color={secondary ? colors.deep : colors.white} />}
      <Text style={[styles.buttonText, secondary && styles.secondaryText]}>{label}</Text>
    </Pressable>
  );
}

export function Field({ label, error, ...props }: TextInputProps & { label: string; error?: string }) {
  return (
    <View style={styles.field}>
      <Text style={styles.label}>{label}</Text>
      <TextInput accessibilityLabel={label} placeholderTextColor={colors.muted}
        style={[styles.input, error && layout.invalidInput]} {...props} />
      {!!error && <Text style={layout.fieldError}>{error}</Text>}
    </View>
  );
}

export function Notice({ children, error }: { children: ReactNode; error?: boolean }) {
  return (
    <View style={[styles.notice, error && styles.error]}>
      <Text accessibilityRole={error ? 'alert' : undefined} accessibilityLiveRegion="polite"
        style={[styles.noticeText, error && styles.errorText]}>{children}</Text>
    </View>
  );
}

export function Avatar({ name, source, small }: { name: string; source?: ImageURISource; small?: boolean }) {
  const [failed, setFailed] = useState<string>();
  const [preview, setPreview] = useState<{ uri: string; authorization: string; image: string }>();
  const uri = source?.uri;
  const authorization = source?.headers?.Authorization;
  useEffect(() => {
    if (!uri || !authorization) return;
    const controller = new AbortController();
    fetch(`${uri}&format=inline`, {
      headers: { Accept: 'application/json', Authorization: authorization }, signal: controller.signal,
    })
      .then((response) => {
        if (!response.ok) throw new Error();
        return response.json() as Promise<{ mime: string; content: string }>;
      })
      .then(({ mime, content }) => {
        if (controller.signal.aborted || !['image/jpeg', 'image/png', 'image/webp'].includes(mime) || !content) return;
        setPreview({ uri, authorization, image: `data:${mime};base64,${content}` });
      })
      .catch(() => undefined);
    return () => controller.abort();
  }, [authorization, uri]);
  const image = authorization
    ? preview?.uri === uri && preview?.authorization === authorization ? { uri: preview.image } : undefined
    : source;
  const initials = name.trim().split(/\s+/).slice(-2).map((part) => part[0]?.toLocaleUpperCase('vi')).join('') || 'TK';
  return (
    <View style={[styles.avatar, small && styles.avatarSmall]}>
      <Text accessible={false} style={[styles.initials, small && styles.initialsSmall]}>{initials}</Text>
      {image?.uri && image.uri !== failed && (
        <Image accessibilityLabel="Ảnh đại diện" source={image}
          onError={() => setFailed(image.uri)} style={[StyleSheet.absoluteFill, styles.avatarImage]} />
      )}
    </View>
  );
}

export function AvatarPicker({ name, value, onChange, source, disabled, onBusyChange }: {
  name: string; value?: string; onChange: (uri?: string) => void; source?: ImageURISource; disabled?: boolean;
  onBusyChange: (busy: boolean) => void;
}) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  async function choose() {
    setBusy(true);
    onBusyChange(true);
    setError('');
    try {
      const result = await launchImageLibraryAsync({ mediaTypes: ['images'], allowsEditing: true, aspect: [1, 1] });
      if (result.canceled) return;
      onChange(await resizePhoto(result.assets[0], 768));
    } catch {
      setError('Chưa mở được ảnh. Hãy kiểm tra quyền truy cập ảnh hoặc chọn ảnh khác.');
    } finally {
      setBusy(false);
      onBusyChange(false);
    }
  }

  return (
    <View style={styles.field}>
      <View style={styles.picker}>
        <Avatar key={value || 'account'} name={name} source={value ? { uri: value } : source} />
        <View style={styles.pickerActions}>
          <Text style={styles.label}>Ảnh đại diện</Text>
          <Button secondary label={value || source ? 'Đổi ảnh' : 'Chọn ảnh'} onPress={choose} disabled={disabled} busy={busy} />
          {value && <Pressable accessibilityRole="button" disabled={disabled || busy} onPress={() => onChange()}>
            <Text style={styles.link}>Bỏ ảnh vừa chọn</Text>
          </Pressable>}
        </View>
      </View>
      {error ? <Notice error>{error}</Notice> : null}
    </View>
  );
}

export const layout = StyleSheet.create({
  stack: { gap: 16 },
  compact: { gap: 8 },
  card: { backgroundColor: colors.white, borderWidth: 1, borderColor: colors.border, borderRadius: 22, padding: 20, gap: 15 },
  title: { color: colors.deep, fontSize: 30, fontWeight: '800', letterSpacing: -0.55, lineHeight: 39 },
  heading: { color: colors.ink, fontSize: 19, fontWeight: '700', lineHeight: 26 },
  text: { color: colors.muted, fontSize: 15, lineHeight: 23 },
  link: { color: colors.deep, fontWeight: '700', fontSize: 15, paddingVertical: 10 },
  invalidInput: { borderColor: colors.error },
  fieldError: { color: colors.error, fontSize: 13, lineHeight: 18 },
});

const styles = StyleSheet.create({
  workerBadge: { alignSelf: 'flex-start', color: colors.deep, backgroundColor: colors.mint,
    paddingHorizontal: 10, paddingVertical: 5, borderRadius: 10, fontWeight: '700' },
  fill: { flex: 1 },
  scroll: { flexGrow: 1, padding: 20, paddingBottom: 28 },
  page: { width: '100%', maxWidth: 520, alignSelf: 'center', gap: 20 },
  header: { paddingHorizontal: 20, backgroundColor: colors.white, borderBottomWidth: StyleSheet.hairlineWidth,
    borderBottomColor: colors.border },
  headerRow: { width: '100%', maxWidth: 520, alignSelf: 'center', minHeight: 64,
    flexDirection: 'row', alignItems: 'center', gap: 8 },
  backButton: { width: 44, height: 44, borderRadius: 22, backgroundColor: colors.white,
    borderWidth: 1, borderColor: colors.border, alignItems: 'center', justifyContent: 'center' },
  backPressed: { backgroundColor: colors.mint },
  backChevron: { width: 10, height: 10, marginLeft: 4, borderTopWidth: 2, borderLeftWidth: 2,
    borderColor: colors.deep, borderTopLeftRadius: 1, transform: [{ rotate: '-45deg' }] },
  headerSpacer: { width: 44 },
  headerBrand: { flex: 1, justifyContent: 'center', gap: 8 },
  headerIcon: { width: 28, height: 28, borderRadius: 8 },
  headerWordmark: { flexShrink: 1, fontSize: 17, fontWeight: '700', letterSpacing: 0.15 },
  brand: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  brandIcon: { height: 46, width: 46, borderRadius: 12 },
  wordmark: { fontWeight: '800', fontSize: 20, color: colors.deep },
  button: { flexDirection: 'row', gap: 8, alignItems: 'center', justifyContent: 'center', minHeight: 48,
    borderRadius: 12, backgroundColor: colors.green, paddingHorizontal: 14, paddingVertical: 10 },
  secondary: { backgroundColor: colors.mint },
  dim: { opacity: 0.66 },
  buttonText: { color: colors.white, fontWeight: '700', fontSize: 15, textAlign: 'center' },
  secondaryText: { color: colors.deep },
  field: { gap: 7 },
  label: { fontWeight: '700', color: colors.ink, fontSize: 14 },
  input: { minHeight: 50, fontSize: 16, color: colors.ink, backgroundColor: colors.white, borderWidth: 1,
    borderColor: colors.border, borderRadius: 12, paddingHorizontal: 13, paddingVertical: 10 },
  notice: { borderRadius: 12, padding: 12, backgroundColor: colors.mint },
  error: { backgroundColor: colors.blush },
  noticeText: { color: colors.deep, fontSize: 14, lineHeight: 21 },
  errorText: { color: colors.error },
  avatar: { width: 80, height: 80, borderRadius: 40, overflow: 'hidden', alignItems: 'center',
    justifyContent: 'center', backgroundColor: colors.mint, borderWidth: 1, borderColor: colors.border },
  avatarSmall: { width: 40, height: 40, borderRadius: 20 },
  avatarImage: { width: '100%', height: '100%' },
  initials: { fontSize: 26, fontWeight: '800', color: colors.deep },
  initialsSmall: { fontSize: 15 },
  picker: { flexDirection: 'row', alignItems: 'center', gap: 14 },
  pickerActions: { flex: 1, alignItems: 'flex-start', gap: 6 },
  link: { color: colors.deep, fontWeight: '600', paddingVertical: 6 },
});
