import { useEffect, useState } from 'react';
import { ActivityIndicator, Text, View } from 'react-native';
import { api, type PageResult } from './api';
import type { ServiceKind } from './catalog';
import { JobCard, JobCategories, type JobSummary } from './JobCards';
import { JobListingScreen } from './JobListingScreen';
import { Button, colors, layout, Notice, Page } from './ui';

export function FindJobsScreen({ token, initialKind, onBack }: { token: string; initialKind?: ServiceKind; onBack: () => void }) {
  const [filter, setFilter] = useState<{ kind?: ServiceKind; page: number }>({ kind: initialKind, page: 1 });
  const [job, setJob] = useState<number>();
  const [attempt, setAttempt] = useState(0);
  const [result, setResult] = useState<{ query: string; attempt: number; jobs?: PageResult<JobSummary>; error?: string }>();
  const query = `requests?scope=latest&page=${filter.page}${filter.kind ? `&kind=${filter.kind}` : ''}`;
  const current = result?.query === query && result.attempt === attempt ? result : undefined;
  const jobs = current?.jobs;

  useEffect(() => {
    let active = true;
    api<PageResult<JobSummary>>(query, { token }).then((data) => {
      if (active) setResult({ query, attempt, jobs: data });
    }).catch((failure: Error) => {
      if (active) setResult({ query, attempt, error: failure.message });
    });
    return () => { active = false; };
  }, [query, token, attempt]);

  if (job !== undefined) {
    return <JobListingScreen id={job} token={token} backLabel="Về tìm việc" onBack={() => setJob(undefined)} />;
  }

  return (
    <Page onBack={onBack}>
      <Text accessibilityRole="header" style={layout.title}>Tìm việc</Text>
      <JobCategories selectedKind={filter.kind ?? 'all'} onSelect={(kind) => setFilter({ kind, page: 1 })} />
      {!current && <ActivityIndicator color={colors.green} />}
      {current?.error && <>
        <Notice error>{current.error}</Notice>
        <Button secondary label="Tải lại tin đăng" onPress={() => setAttempt((value) => value + 1)} />
      </>}
      {jobs?.data.length === 0 && <Notice>Chưa có tin đang tìm thợ trong danh mục này.</Notice>}
      {jobs?.data.map((entry) => <JobCard key={entry.id} job={entry} onSelect={setJob} />)}
      {jobs && jobs.last_page > 1 && <View style={layout.compact}>
        {filter.page > 1 && <Button secondary label="Trang trước" onPress={() => setFilter({ ...filter, page: filter.page - 1 })} />}
        {filter.page < jobs.last_page && <Button secondary label="Trang sau" onPress={() => setFilter({ ...filter, page: filter.page + 1 })} />}
      </View>}
    </Page>
  );
}
