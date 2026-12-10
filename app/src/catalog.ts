import { useEffect, useState } from 'react';
import { api } from './api';

export const serviceKinds = [
  { id: 'repair', name: 'Sửa đồ hỏng' },
  { id: 'installation', name: 'Lắp đặt' },
  { id: 'renovation', name: 'Cải tạo' },
] as const;

export type ServiceKind = typeof serviceKinds[number]['id'];
export const thanhHoaCode = '38';
type Named = { id: number; name: string };
type Catalog = {
  provinces: { code: string; name: string }[];
  categories: (Named & { kind: ServiceKind })[];
  areas: Named[];
};

export function useCatalog(province: string) {
  const [request, setRequest] = useState<{ province: string; data?: Catalog; error?: string }>();
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    let current = true;
    const scope = province || thanhHoaCode;
    api<Catalog>(`catalog?province_code=${encodeURIComponent(scope)}`).then((data) => {
      if (current) setRequest({ province, data });
    }).catch((failure: Error) => {
      if (current) setRequest({ province, error: failure.message });
    });
    return () => { current = false; };
  }, [province, attempt]);

  const matching = request?.province === province ? request : undefined;
  return {
    provinces: request?.data?.provinces ?? [],
    categories: request?.data?.categories ?? [],
    areas: province ? matching?.data?.areas ?? [] : [],
    loading: !matching,
    error: matching?.error,
    retry: () => { setRequest(undefined); setAttempt((value) => value + 1); },
  };
}
