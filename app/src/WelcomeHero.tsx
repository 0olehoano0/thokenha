import { useEffect, useState } from 'react';
import { AppState, Image, Pressable, StyleSheet, Text, View } from 'react-native';
import { api } from './api';
import { colors } from './ui';

const defaultImage = require('../assets/welcome-hero.jpg');
const imageTypes = ['image/jpeg', 'image/png', 'image/webp'];

export function useWelcomeImage() {
  const [image, setImage] = useState<string>();

  useEffect(() => {
    let active = true;
    let request = 0;
    function refresh() {
      const current = ++request;
      void api<{ mime: string; content: string } | undefined>('app/welcome-image?format=inline').then((data) => {
        if (!active || current !== request) return;
        setImage(data?.content && imageTypes.includes(data.mime) ? `data:${data.mime};base64,${data.content}` : undefined);
      }).catch(() => undefined);
    }

    refresh();
    const listener = AppState.addEventListener('change', (state) => { if (state === 'active') refresh(); });
    return () => { active = false; listener.remove(); };
  }, []);

  return image;
}

export function WelcomeHero({ image, title, compact, action }: {
  image?: string; title: string; compact?: boolean; action?: { label: string; onPress: () => void };
}) {
  const [failedImage, setFailedImage] = useState<string>();
  const customImage = image && image !== failedImage ? image : undefined;

  return (
    <View style={styles.card}>
      <View style={[styles.photoFrame, compact && styles.compactPhoto]}>
        <Image accessible={false} source={customImage ? { uri: customImage } : defaultImage}
          onError={customImage ? () => setFailedImage(customImage) : undefined}
          resizeMode="cover" style={styles.photo} />
      </View>
      <View style={[styles.caption, compact && styles.compactCaption]}>
        <Text accessibilityRole="header" style={[styles.title, compact && styles.compactTitle]}>{title}</Text>
        {action && <Pressable accessibilityRole="button" accessibilityLabel={action.label} onPress={action.onPress}
          style={({ pressed }) => [styles.action, pressed && styles.pressed]}>
          <Text style={styles.actionLabel}>{action.label}</Text>
          <Text accessible={false} style={styles.actionArrow}>→</Text>
        </Pressable>}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  card: { borderRadius: 24, overflow: 'hidden', backgroundColor: colors.deep },
  photoFrame: { width: '100%', aspectRatio: 1.9, backgroundColor: colors.mint },
  compactPhoto: { aspectRatio: 2 },
  photo: { position: 'absolute', top: 0, left: 0, width: '100%', height: '100%' },
  caption: { paddingHorizontal: 20, paddingVertical: 18, gap: 12 },
  compactCaption: { paddingVertical: 14 },
  title: { color: colors.white, fontSize: 27, lineHeight: 33, fontWeight: '800' },
  compactTitle: { fontSize: 20, lineHeight: 26 },
  action: { alignSelf: 'flex-start', flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 44,
    backgroundColor: colors.white, borderRadius: 22, paddingHorizontal: 16 },
  pressed: { backgroundColor: colors.mint },
  actionLabel: { color: colors.deep, fontSize: 15, fontWeight: '700' },
  actionArrow: { color: colors.green, fontSize: 20 },
});
