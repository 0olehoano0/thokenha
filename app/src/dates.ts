const zone = { timeZone: 'Asia/Ho_Chi_Minh' };
const formats = {
  date: new Intl.DateTimeFormat('vi-VN', { ...zone, dateStyle: 'short' }),
  day: new Intl.DateTimeFormat('vi-VN', { ...zone, day: 'numeric', month: 'numeric' }),
  time: new Intl.DateTimeFormat('vi-VN', { ...zone, dateStyle: 'short', timeStyle: 'short' }),
};

export function formatApiDate(value: string | null | undefined, format: keyof typeof formats = 'date') {
  if (!value) return '';
  const date = new Date(value.includes(' ') ? value.replace(' ', 'T') + 'Z' : value);
  return Number.isFinite(date.getTime()) ? formats[format].format(date) : '';
}
