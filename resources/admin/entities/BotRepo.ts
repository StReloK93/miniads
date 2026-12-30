import { api } from "@shared/composables/useFetch";

export type BotProvider = "gemini" | "openai" | "regex";
export type BotSetting = {
   is_enabled: boolean;
   hourly_limit: number;
   daily_limit: number;
   channels: string;
   telegram_post_enabled: boolean;
   telegram_start_hour: number;
   telegram_end_hour: number;
   ai_provider: BotProvider;
   ai_api_key: string;
};
export type BotStats = {
   total_bot_products: number;
   total_user_products: number;
   today_imported_count: number;
   last_run_at: string | null;
   ai_usage: { tokens: number; requests: number; limit: number };
   ai_models: { gemini: string | null; openai: string | null };
   ai_keys: { gemini: boolean; openai: boolean };
   today_seen: Record<string, number>;
};
export type ImportedProduct = {
   id: number;
   title: string;
   price: number | null;
   category: string | null;
   district: string | null;
   images: string[];
};
/** imported — qo'shildi, exists — avval qo'shilgan, qolgani — xato */
export type ImportResponse = { status: string; message: string; parsed_by?: "ai" | "rules" | null; product?: ImportedProduct | null };

/** Kanallardan e'lon olish: avtomatik (sozlama) va qo'lda (havola yoki matn) */
export default {
   settings() {
      return api.get<{ setting: Partial<Record<keyof BotSetting, BotSetting[keyof BotSetting] | null>> | null; stats?: BotStats }>("admin/bot-settings");
   },
   saveSettings(setting: BotSetting) {
      return api.post<{ message?: string }>("admin/bot-settings", setting);
   },
   /** Navbatdagi soatni kutmasdan bitta sikl */
   runNow() {
      return api.post<{ message?: string }>("admin/bot-settings/run-now");
   },
   importUrl(url: string, publish: boolean) {
      return api.post<ImportResponse>("admin/bot-import-url", { url, publish });
   },
   importText(payload: { text: string; publish: boolean; duration: "category" | "days" | "permanent"; days: number; images: File[] }) {
      const body = new FormData();
      body.append("text", payload.text);
      body.append("publish", payload.publish ? "1" : "0");
      body.append("duration", payload.duration);
      if (payload.duration === "days") body.append("days", String(payload.days));
      payload.images.forEach((image) => body.append("images[]", image));

      return api.post<ImportResponse>("admin/bot-import-text", body, { headers: { "Content-Type": "multipart/form-data" } });
   },
};
