import { api } from "@shared/composables/useFetch";

export type PostTarget = "channel" | "bot";
/** Bot obunachilaridan kimga: nomi va hozir nechta odam */
export type PostAudience = { value: string; label: string; count: number };
export type PostDefaults = { channels: string[]; button_text: string; button_url: string; audiences: PostAudience[] };

export type PostPayload = {
   text: string;
   photo: File | null;
   button_text: string | null;
   button_url: string | null;
   targets: PostTarget[];
   audience: string;
   /** "2026-12-30T10:00", Toshkent vaqti; null — hozir */
   publish_at: string | null;
   test?: boolean;
};

export type ScheduledPost = {
   id: number;
   text: string;
   button_text: string | null;
   button_url: string | null;
   targets: PostTarget[];
   audience: string;
   status: "waiting" | "sending" | "sent" | "failed";
   /** Yuborilgach — natija, bo'lmasa — sababi */
   result: string | null;
   has_photo: boolean;
   publish_at: string;
};

/** Bot obunachilariga yuborilgan post va uning hisobi */
export type BroadcastItem = {
   id: number;
   text: string;
   /** Hammaga emas, tanlangan odamlarga yuborilgan bo'lsa */
   audience: string | null;
   total: number;
   sent: number;
   failed: number;
   author: string | null;
   created_at: string;
   finished_at: string | null;
};

export type LivePost = { enabled: boolean; posted: boolean; channels: string[]; preview: string; buttons: string[] };

/** Kanal va bot obunachilariga postlar */
export default {
   defaults() {
      return api.get<PostDefaults>("admin/channel-post");
   },
   /** Kanal(lar)ga va/yoki bot obunachilariga, hozir yoki belgilangan vaqtda; test — faqat adminning o'ziga */
   send(payload: PostPayload) {
      // FormData'da true "true" bo'lib ketadi — Laravel boolean qoidasi uni qabul qilmaydi
      return api.post<{ message: string }>("admin/channel-post", { ...payload, test: payload.test ? 1 : 0 }, {
         headers: { "Content-Type": "multipart/form-data" },
      });
   },
   /** Yuborishdagi o'sha Telegram HTML (oldindan ko'rish uchun) */
   preview(text: string) {
      return api.post<{ html: string; length: number }>("admin/post-preview", { text });
   },
   scheduled() {
      return api.get<ScheduledPost[]>("admin/scheduled-posts");
   },
   cancelScheduled(id: number) {
      return api.delete<{ message: string }>(`admin/scheduled-posts/${id}`);
   },
   broadcasts() {
      return api.get<BroadcastItem[]>("admin/broadcasts");
   },
   /** Kanaldagi qadalgan "jonli" post (tezkor bo'limlardagi faol e'lonlar soni) */
   live() {
      return api.get<LivePost>("admin/channel-live-post");
   },
   updateLive(enabled: boolean) {
      return api.post<{ message: string }>("admin/channel-live-post", { enabled });
   },
};
