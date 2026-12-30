import { api } from "@shared/composables/useFetch";

export type CheckStatus = "ok" | "warning" | "danger" | "off";
export type SystemCheck = { key: string; label: string; status: CheckStatus; value: string; note: string | null };
export type SystemState = {
   checks: SystemCheck[];
   failed_jobs: { id: number; label: string; error: string; failed_at: string }[];
   backups: { directory: string; keep_days: number; total: number; files: { name: string; size: number; created_at: string }[] };
};

export type InstagramForm = {
   stories_enabled: boolean;
   bot_enabled: boolean;
   daily_limit: number;
   window_start: string;
   window_end: string;
   interval_minutes: number;
};
export type InstagramStory = {
   id: number;
   status: "generated" | "pending" | "published" | "failed";
   error: string | null;
   dry_run: boolean;
   category: string;
   product: { id: number; title: string } | null;
   image: string | null;
   created_at: string;
};
export type InstagramState = {
   /** false — serverdagi .env da butunlay o'chirilgan */
   available: boolean;
   configured: boolean;
   dry_run: boolean;
   token_expires_at: string | null;
   settings: InstagramForm;
   jitter_minutes: number;
   today: number;
   next_at: string | null;
   stories: InstagramStory[];
};

/** Tizim holati, baza nusxasi va Instagram */
export default {
   state() {
      return api.get<SystemState>("admin/system");
   },
   backup() {
      return api.post<{ message: string }>("admin/system/backup");
   },
   instagram() {
      return api.get<InstagramState>("admin/instagram");
   },
   saveInstagram(form: InstagramForm) {
      return api.post<{ message: string }>("admin/instagram", form);
   },
};
