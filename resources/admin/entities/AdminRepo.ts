import { api } from "@shared/composables/useFetch";

/** Admin foydalanuvchiga yozgan ogohlantirish/tushuntirish */
export type AdminMessageItem = {
   id: number;
   type: "warning" | "info";
   body: string;
   telegram_sent: boolean;
   read_at: string | null;
   created_at: string;
   product: { id: number; title: string } | null;
};

/** Foydalanuvchining ilovadagi bir kunlik yo'li */
export type JourneyEvent = { t: string | null; e: string; r: string | null; label: string | null };
export type JourneyResponse = {
   user: { id: number; name: string; username: string | null; district: string | null };
   date: string;
   dates: string[];
   raw_days: number;
   events: JourneyEvent[];
};

/** Bot obunachilariga yuborilgan post va uning hisobi */
export type BroadcastItem = {
   id: number;
   text: string;
   total: number;
   sent: number;
   failed: number;
   author: string | null;
   created_at: string;
   finished_at: string | null;
};

/** Kim (foydalanuvchi bo'lsa); mehmon — null */
export type InsightUser = { id: number; name: string; username: string | null } | null;

/** Qidiruv statistikasi: "necha kishi" asosiy, "necha marta" ikkinchi darajali */
export type SearchQueryRow = { query: string; people: number; searches: number; avg_results: number | null; last_at: string };
export type SearcherRow = {
   visitor: string;
   user: InsightUser;
   searches: number;
   queries: number;
   empty: number;
   last_at: string;
   recent: { query: string; found: boolean; at: string }[];
};
export type AdLikeRow = { query: string; visitor: string; user: InsightUser; at: string; posted_after: boolean };
export type SearchStats = {
   days: number;
   date: string | null;
   total: number;
   people: number;
   people_registered: number;
   people_empty: number;
   daily: { date: string; people: number; searches: number }[];
   top: SearchQueryRow[];
   not_found: SearchQueryRow[];
   searchers: SearcherRow[];
   ad_like: AdLikeRow[];
   ad_like_people: number;
};

/** Kuzatuvlar (saqlangan qidiruvlar) — kim nimani kuzatyapti */
export type SavedSearchStats = {
   summary: { searches: number; people: number; active: number; paused: number; unreachable: number; notified_week: number };
   top: { query: string; people: number }[];
   people: {
      user: NonNullable<InsightUser>;
      reachable: boolean;
      last_at: string | null;
      items: { id: number; label: string; query: string; is_paused: boolean; created_at: string | null; last_notified_at: string | null }[];
   }[];
};

/** Kategoriyalar: kirishlar (e'lon ko'rishi, bo'lim ochilishi) va e'lonlar (odamlar / AI) */
export type CategoryStatsScope = "active" | "7" | "30" | "all";
export type CategoryStatRow = {
   id: number;
   name: string;
   parent_id: number | null;
   deleted: boolean;
   views: number;
   opens: number;
   people: number;
   ai: number;
};
export type CategoryStats = {
   scope: CategoryStatsScope;
   visits_since: string | null;
   generated_at: string;
   totals: { views: number; opens: number; people: number; ai: number };
   categories: CategoryStatRow[];
};

/** Jarayon voronkasi (noyob odamlar) va hafta kuni × soat */
export type ProcessStats = {
   days: number;
   raw_days: number;
   funnel: Record<"visited" | "viewed" | "searched" | "contacted" | "favorited" | "watched" | "create_started" | "created", number>;
   registered: number;
   guests: number;
   /** [0 — dushanba … 6 — yakshanba][soat 0–23] */
   heatmap: number[][];
   hours: number[];
};

/** Ro'yxatdan o'tganlar faolligi: kunlar, necha kun kirgani, sodiqlar */
export type AudienceStats = {
   summary: { users: number; today: number; yesterday: number; week: number; loyal: number; loyal_min_days: number };
   daily: { date: string; new: number; returning: number }[];
   frequency: { label: string; value: number }[];
   loyal: {
      id: number;
      name: string;
      username: string | null;
      district: string | null;
      visit_days: number;
      week_days: number;
      first_date: string;
      last_date: string;
      last_active_at: string | null;
      products_count: number;
   }[];
};

export default {
   sendMessage(payload: { product_id?: number; user_id?: number; type: "warning" | "info"; body: string }) {
      return api.post<{ message: string; item: AdminMessageItem }>("admin/messages", payload);
   },
   userJourney(userId: number, date?: string) {
      return api.get<JourneyResponse>(`admin/users/${userId}/journey`, { params: date ? { date } : undefined });
   },
   userMessages(userId: number) {
      return api.get<AdminMessageItem[]>(`admin/users/${userId}/messages`);
   },
   /** Bitta kun bo'yicha hisobot (bosh sahifa) */
   day(date: string) {
      return api.get("admin/day", { params: { date } });
   },
   dashboard() {
      return api.get("admin/dashboard");
   },
   products(params?: Record<string, any>) {
      return api.get("admin/products", { params });
   },
   updateProductStatus(id: number, status: "active" | "inactive") {
      return api.patch(`admin/products/${id}/status`, { status });
   },
   /** Muddat: N kun, muddatsiz (expires_at = null) yoki kategoriya bo'yicha */
   updateProductExpiry(id: number, duration: "category" | "days" | "permanent", days?: number) {
      return api.patch<{ message: string }>(`admin/products/${id}/expiry`, { duration, days });
   },
   deleteProduct(id: number) {
      return api.delete(`admin/products/${id}`);
   },
   restoreProduct(id: number) {
      return api.post(`admin/products/${id}/restore`);
   },
   forceDeleteProduct(id: number) {
      return api.delete(`admin/products/${id}/force`);
   },
   resolveReports(id: number) {
      return api.post(`admin/products/${id}/reports/resolve`);
   },
   bulkProducts(ids: number[], action: "archive" | "restore" | "activate" | "deactivate" | "resolve") {
      return api.post<{ message: string }>("admin/products/bulk", { ids, action });
   },
   /** Vitrinalar: status — pending / approved / rejected (bo'sh — hammasi) */
   vitrinas(status?: string) {
      return api.get("admin/vitrinas", { params: status ? { status } : undefined });
   },
   updateVitrina(id: number, payload: { status?: string; is_verified?: boolean; reject_reason?: string }) {
      return api.patch(`admin/vitrinas/${id}`, payload);
   },
   /** Vitrinani butunlay o'chirish: mahsulotlar, logo, muqova va rasmlar diskdan ham */
   deleteVitrina(id: number) {
      return api.delete(`admin/vitrinas/${id}`);
   },
   searchStats(params: { date?: string; days?: number }) {
      return api.get<SearchStats>("admin/search-stats", { params });
   },
   savedSearches() {
      return api.get<SavedSearchStats>("admin/saved-searches");
   },
   process(days: number) {
      return api.get<ProcessStats>("admin/process", { params: { days } });
   },
   audience() {
      return api.get<AudienceStats>("admin/audience");
   },
   categoryStats(scope: CategoryStatsScope) {
      return api.get<CategoryStats>("admin/category-stats", { params: { scope } });
   },
   activity(params: { date?: string; days?: number }) {
      return api.get("admin/activity", { params });
   },
   moderation() {
      return api.get<{ banned_words: string }>("admin/moderation");
   },
   updateModeration(bannedWords: string) {
      return api.post<{ message: string; count: number }>("admin/moderation", { banned_words: bannedWords });
   },
   users(params?: Record<string, any>) {
      return api.get("admin/users", { params });
   },
   updateUserRole(id: number, role: "admin" | "user") {
      return api.patch(`admin/users/${id}/role`, { role });
   },
   blockUser(id: number, archiveProducts: boolean) {
      return api.post<{ message: string }>(`admin/users/${id}/block`, { archive_products: archiveProducts });
   },
   /** Kanal a'zoligini hozir Telegram'dan qayta so'rash */
   checkUserChannels(id: number) {
      return api.post<{ message: string; channel_ids: string[]; channels_checked_at: string | null }>(
         `admin/users/${id}/check-channels`,
      );
   },
   unblockUser(id: number) {
      return api.post<{ message: string }>(`admin/users/${id}/unblock`);
   },
   channelPostDefaults() {
      return api.get<{ channels: string[]; button_text: string; button_url: string; bot_audience: number }>(
         "admin/channel-post",
      );
   },
   /** Kanal(lar)ga va/yoki bot obunachilariga; test=1 — faqat adminning o'ziga */
   sendChannelPost(payload: {
      text: string;
      photo: File | null;
      button_text: string | null;
      button_url: string | null;
      targets: ("channel" | "bot")[];
      test?: boolean;
   }) {
      // FormData'da true "true" bo'lib ketadi — Laravel boolean qoidasi uni qabul qilmaydi
      return api.post<{ message: string }>("admin/channel-post", { ...payload, test: payload.test ? 1 : 0 }, {
         headers: { "Content-Type": "multipart/form-data" },
      });
   },
   /** Yuborishdagi o'sha Telegram HTML (oldindan ko'rish uchun) */
   postPreview(text: string) {
      return api.post<{ html: string; length: number }>("admin/post-preview", { text });
   },
   broadcasts() {
      return api.get<BroadcastItem[]>("admin/broadcasts");
   },
   /** Kanaldagi qadalgan "jonli" post (tezkor bo'limlardagi faol e'lonlar soni) */
   channelLivePost() {
      return api.get<{ enabled: boolean; posted: boolean; channels: string[]; preview: string; buttons: string[] }>(
         "admin/channel-live-post",
      );
   },
   updateChannelLivePost(enabled: boolean) {
      return api.post<{ message: string }>("admin/channel-live-post", { enabled });
   },
   reference(kind: "districts" | "price-types") {
      return api.get(kind);
   },
   storeReference(kind: "districts" | "price-types", values: Record<string, any>) {
      return api.post(kind, values);
   },
   updateReference(kind: "districts" | "price-types", id: number, values: Record<string, any>) {
      return api.put(`${kind}/${id}`, values);
   },
   deleteReference(kind: "districts" | "price-types", id: number) {
      return api.delete(`${kind}/${id}`);
   },
};
