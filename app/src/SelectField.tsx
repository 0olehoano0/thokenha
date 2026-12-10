import { useState } from 'react';
import { FlatList, Modal, Pressable, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { Button, colors, Field, layout } from './ui';

function normalize(value: string) {
  return value.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd');
}

export function SelectField({ label, value, options, onChange, disabled, placeholder, error }: {
  label: string;
  value: string;
  options: { id: string; name: string }[];
  onChange: (value: string) => void;
  disabled?: boolean;
  placeholder?: string;
  error?: string;
}) {
  const [open, setOpen] = useState(false);
  const [search, setSearch] = useState('');
  const selection = options.find((option) => option.id === value);
  const matching = options.filter((option) => normalize(option.name).includes(normalize(search.trim())));

  return (
    <View style={styles.field}>
      <Text style={styles.label}>{label}</Text>
      <Pressable accessibilityRole="button" accessibilityLabel={`${label}, ${selection?.name ?? 'Chưa chọn'}`}
        accessibilityState={{ disabled: !!disabled }} disabled={disabled} onPress={() => { setSearch(''); setOpen(true); }}
        style={[styles.trigger, disabled && styles.disabled, error && layout.invalidInput]}>
        <Text style={layout.text}>{selection?.name ?? placeholder ?? 'Chọn mục'}</Text>
        <Text style={styles.caret}>▾</Text>
      </Pressable>
      {!!error && <Text style={layout.fieldError}>{error}</Text>}
      {open && <Modal visible onRequestClose={() => setOpen(false)} animationType="slide" presentationStyle="pageSheet">
        <SafeAreaView style={styles.panel}>
          <Text accessibilityRole="header" style={layout.heading}>{label}</Text>
          {options.length > 10 && <Field label="Tìm trong danh sách" value={search} onChangeText={setSearch} />}
          <FlatList data={matching} keyExtractor={(option) => option.id} keyboardShouldPersistTaps="handled"
            ListEmptyComponent={<Text style={layout.text}>Không có kết quả.</Text>}
            renderItem={({ item }) => (
              <Pressable accessibilityRole="button" accessibilityState={{ selected: item.id === value }}
                style={[styles.option, item.id === value && styles.active]} onPress={() => {
                  onChange(item.id);
                  setOpen(false);
                }}>
                <Text style={layout.text}>{item.name}</Text>
              </Pressable>
            )} />
          <Button secondary label="Đóng" onPress={() => setOpen(false)} />
        </SafeAreaView>
      </Modal>}
    </View>
  );
}

const styles = StyleSheet.create({
  field: { gap: 7 },
  label: { fontWeight: '700', color: colors.ink, fontSize: 14 },
  trigger: { backgroundColor: colors.white, borderWidth: 1, borderColor: colors.border, borderRadius: 12, minHeight: 50,
    paddingHorizontal: 13, paddingVertical: 10, flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8 },
  disabled: { opacity: 0.55 },
  caret: { color: colors.deep, fontSize: 17 },
  panel: { flex: 1, backgroundColor: colors.paper, padding: 20, gap: 12 },
  option: { borderBottomWidth: 1, borderColor: colors.border, minHeight: 48, justifyContent: 'center', paddingHorizontal: 12, paddingVertical: 10 },
  active: { backgroundColor: colors.mint },
});
