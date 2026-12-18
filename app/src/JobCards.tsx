import { Pressable, StyleSheet, Text, View } from 'react-native';
import { serviceKinds, type ServiceKind } from './catalog';
import { formatApiDate } from './dates';
import { colors, layout } from './ui';

export type JobSummary = { id: number; title: string; area: string; category: string; created_at: string | null };

export function JobCard({ job, onSelect }: { job: JobSummary; onSelect: (id: number) => void }) {
  const published = formatApiDate(job.created_at, 'time');
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={`Xem tin ${job.title}`}
      onPress={() => onSelect(job.id)} style={[layout.card, styles.card]}>
      <View style={styles.body}>
        <Text style={styles.title}>{job.title}</Text>
        <Text style={styles.meta}>{job.category} · {job.area}</Text>
        {!!published && <Text style={styles.meta}>Đăng lúc {published}</Text>}
      </View>
      <Text accessible={false} style={styles.meta}>›</Text>
    </Pressable>
  );
}

const categories = [{ id: undefined, name: 'Tất cả' }, ...serviceKinds];

export function JobCategories({ selectedKind, onSelect }: {
  selectedKind?: ServiceKind | 'all'; onSelect: (kind?: ServiceKind) => void;
}) {
  return (
    <View style={styles.categories}>
      {categories.map(({ id, name }) => {
        const active = selectedKind === (id ?? 'all');
        return (
          <Pressable key={name} accessibilityRole="button" accessibilityState={selectedKind ? { selected: active } : undefined}
            onPress={() => onSelect(id)} style={[styles.category, active && styles.selected]}>
            <Text style={[styles.categoryText, active && styles.selectedText]}>{name}</Text>
          </Pressable>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { flexDirection: 'row', alignItems: 'flex-start', gap: 10, borderRadius: 15, padding: 13 },
  body: { flex: 1, gap: 4 },
  title: { color: colors.ink, fontSize: 15, fontWeight: '700', lineHeight: 20 },
  meta: { color: colors.muted, fontSize: 13, lineHeight: 18 },
  categories: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  category: { minHeight: 44, paddingHorizontal: 13, justifyContent: 'center', borderRadius: 12,
    backgroundColor: colors.white, borderColor: colors.border, borderWidth: 1 },
  selected: { backgroundColor: colors.deep, borderColor: colors.deep },
  categoryText: { color: colors.deep, fontWeight: '700' },
  selectedText: { color: colors.white },
});
