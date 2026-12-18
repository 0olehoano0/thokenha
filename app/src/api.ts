import { File } from 'expo-file-system';
import { fetch as expoFetch } from 'expo/fetch';
import { Platform } from 'react-native';

const defaultHost = Platform.OS === 'android' ? '10.0.2.2' : '127.0.0.1';
export const apiUrl = (process.env.EXPO_PUBLIC_API_URL?.trim() || `http://${defaultHost}:8000/api/v1`).replace(/\/+$/, '');

export type Account = {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  active_role: 'customer' | 'worker';
  worker_status: 'pending' | 'approved' | 'rejected' | null;
  avatar_url: string | null;
};

export type Session = { token: string; user: Account };
export type News = { id: number; slug: string; title: string; summary: string | null; published_at: string; thumbnail_url: string | null };
export type PageResult<T> = { data: T[]; current_page: number; last_page: number };

export class ApiError extends Error {
  constructor(public status: number, message: string, public fieldErrors?: Record<string, string[]>, public code?: string) {
    super(message);
  }
}

export async function fileForm(fields: Record<string, string>, files: { field: string; uri: string }[]): Promise<FormData> {
  const form = new FormData();
  for (const [key, value] of Object.entries(fields)) {
    form.append(key, value);
  }
  for (const { field, uri } of files) {
    if (Platform.OS === 'web') {
      const image = await fetch(uri);
      if (!image.ok) throw new ApiError(0, 'Không đọc được ảnh đã chọn. Vui lòng chọn lại ảnh.');
      form.append(field, await image.blob(), 'photo.jpg');
    } else {
      const image = new File(uri);
      if (!image.exists || image.size === 0) {
        throw new ApiError(0, 'Không đọc được ảnh đã chọn. Vui lòng chọn lại ảnh.');
      }
      form.append(field, image);
    }
  }
  return form;
}

export async function avatarPayload(uri: string) {
  try {
    if (Platform.OS !== 'web') {
      const image = new File(uri);
      if (image.exists && image.size > 0) return { avatar_base64: await image.base64() };
    } else {
      const image = await fetch(uri);
      if (image.ok) {
        const dataUrl = await imageDataUrl(await image.blob());
        return { avatar_base64: dataUrl.split(',')[1] };
      }
    }
  } catch {
    // The draft stays available so the user can replace the unreadable file.
  }
  throw new ApiError(0, 'Không đọc được ảnh đã chọn. Vui lòng chọn lại ảnh.');
}

export function imageDataUrl(blob: Blob): Promise<string> {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onerror = () => reject(reader.error);
    reader.onload = () => typeof reader.result === 'string' ? resolve(reader.result) : reject();
    reader.readAsDataURL(blob);
  });
}

export function avatarSource(account: Account, token: string) {
  const prefix = '/api/v1/me/avatar?';
  if (!account.avatar_url?.startsWith(prefix)) return undefined;
  return { uri: `${apiUrl}/me/avatar?${account.avatar_url.slice(prefix.length)}`, headers: { Authorization: `Bearer ${token}` } };
}

export async function api<T>(path: string, options: {
  method?: string;
  body?: Record<string, string> | FormData;
  token?: string;
} = {}): Promise<T> {
  const { method = 'GET', body, token } = options;
  const multipart = body instanceof FormData;
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (token) headers.Authorization = `Bearer ${token}`;
  if (body && !multipart) headers['Content-Type'] = 'application/json';
  const send = multipart && Platform.OS !== 'web' ? expoFetch : fetch;
  const controller = new AbortController();
  const timeout = setTimeout(() => controller.abort(), multipart ? 45000 : 20000);
  try {
    const response = await send(`${apiUrl}/${path}`, {
      method, headers, signal: controller.signal,
      body: multipart ? body : body ? JSON.stringify(body) : undefined,
    });
    if (response.status === 204) return undefined as T;
    const data = await response.json().catch(() => undefined);
    if (!response.ok || !data) {
      const errors = data?.errors as Record<string, string[]> | undefined;
      const first = errors && Object.values(errors).flat()[0];
      const fallback = response.status === 429 ? 'Bạn thao tác quá nhanh. Vui lòng thử lại sau.' : 'Máy chủ chưa xử lý được yêu cầu.';
      throw new ApiError(response.status, first || data?.message || fallback, errors, data?.code);
    }
    return data as T;
  } catch (error) {
    if (error instanceof ApiError) throw error;
    if (controller.signal.aborted) {
      throw new ApiError(0, multipart ? 'Tải ảnh quá thời gian chờ. Vui lòng thử lại.' : 'Máy chủ phản hồi quá chậm. Vui lòng thử lại.');
    }
    if (multipart) throw new ApiError(0, 'Chưa gửi được ảnh. Vui lòng kiểm tra kết nối và thử lại.');
    throw new ApiError(0, 'Chưa kết nối được với máy chủ. Vui lòng kiểm tra mạng và thử lại.');
  } finally {
    clearTimeout(timeout);
  }
}
