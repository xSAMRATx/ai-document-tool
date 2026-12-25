import axios from 'axios';

export const api = axios.create({ baseURL: '/api', headers: { Accept: 'application/json' } });
api.interceptors.request.use((config) => {
  const token = localStorage.getItem('docmind_token');
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});

export interface User { id: number; name: string; email: string }
export interface Tag { id: number; name: string; slug: string; documents_count?: number }
export interface Doc {
  id: number; title: string; original_name: string; extension: string; file_size: number;
  status: string; has_file: boolean; word_count: number; summary: string | null; summary_provider: string | null;
  keywords: string[]; chunks_count?: number; tags?: Tag[]; created_at: string;
}
export interface Chunk { id: number; position: number; content: string; word_count: number }
export interface Citation { chunk_id: number; document_id?: number | null; document_title?: string | null; position: number; excerpt: string }
export interface Question { id: number; document_id?: number | null; question: string; answer: string; provider: string; citations: Citation[] | null; created_at: string }
export interface Dashboard {
  documents: number; words: number; tags: number; questions: number;
  usage: Record<string, number>; provider: string; remote_configured: boolean; max_upload_kb: number;
}
export function errorMessage(e: unknown): string {
  if (axios.isAxiosError(e)) {
    const data = e.response?.data as { message?: string; errors?: Record<string, string[]> } | undefined;
    const first = data?.errors ? Object.values(data.errors)[0]?.[0] : undefined;
    return first || data?.message || e.message;
  }
  return 'Something went wrong. Please try again.';
}
export function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}
