import { api } from "@shared/composables/useFetch";
import { IAiDraftResponse, IPaginatedResponse, IProduct, IProductPayload, ISearchResult } from "@shared/types";

export interface ITripsSummary {
   category_id: number;
   count: number;
   latest: { id: number; from: string | null; to: string | null; time: string | null } | null;
}
const baseURL = "products";

export default {
   index() {
      return api.get<IProduct[]>(`${baseURL}`);
   },
   store(formData: IProductPayload) {
      return api.post<{ message: string; id: number; title?: string }>(`${baseURL}`, formData, {
         headers: {
            "Content-Type": "multipart/form-data",
         },
      });
   },
   show(id: string | number) {
      return api.get<IProduct>(`${baseURL}/${id}`);
   },
   /** "Matn bilan e'lon": AI matndan forma qiymatlarini tayyorlaydi (e'lon saqlanmaydi) */
   aiDraft(text: string) {
      return api.post<IAiDraftResponse>(`${baseURL}/ai-draft`, { text });
   },
   /** Bugun AI bilan yana necha marta joylash mumkin (admin uchun remaining = null) */
   aiDraftQuota() {
      return api.get<{ limit: number; remaining: number | null }>(`${baseURL}/ai-draft/quota`);
   },
   edit(id: string | number) {
      return api.get<IProduct>(`${baseURL}/${id}/edit`);
   },
   update(id: string | number, formData: IProductPayload) {
      return api.post<IProduct>(`${baseURL}/${id}`, formData, {
         headers: {
            "Content-Type": "multipart/form-data",
         },
      });
   },
   /** params — qo'shimcha filtrlar (root_category_id va boshqalar, ProductFilters) */
   feed(page: number = 1, perPage: number = 12, params: Record<string, unknown> = {}) {
      return api.get<IPaginatedResponse<IProduct>>(`${baseURL}/custom/feed`, {
         params: { ...params, page, per_page: perPage },
      });
   },
   /** Bosh sahifadagi qatnovlar qatori: oxirgi 24 soat; bo'lim yo'q bo'lsa null */
   trips() {
      return api.get<ITripsSummary | null>(`${baseURL}/custom/trips`);
   },
   latestTen() {
      return api.get<IProduct[]>(`${baseURL}/custom/latest_ten`);
   },

   /** sold — egasi "Sotildi" deb to'xtatdi */
   deactivate(id: string | number, sold = false) {
      return api.post(`${baseURL}/${id}/deactivate`, { sold });
   },

   activate(id: string | number) {
      return api.post(`${baseURL}/${id}/activate`, {});
   },

   /** owner: "bot" — admin uchun Telegram assistent qo'ygan e'lonlar */
   myAds(status: string, owner?: "bot") {
      return api.get<IProduct[]>(`${baseURL}/custom/my_ads/${status}`, { params: owner ? { owner } : undefined });
   },

   /** params: search + ro'yxat filtrlari (features/filters/listFilters → toQueryParams) */
   search(params: { search: string } & Record<string, unknown>) {
      return api.get<ISearchResult>(`${baseURL}/custom/search`, {
         params,
      });
   },

   /** Shu filtrlar bilan nechta faol e'lon qoladi (filtr oynasidagi "12 ta e'lonni ko'rsatish" uchun) */
   count(params: Record<string, unknown>) {
      return api.get<{ count: number }>(`${baseURL}/custom/count`, { params });
   },

   delete(id: string | number) {
      return api.delete(`${baseURL}/${id}`);
   },

   report(id: string | number, payload: { reason: string; comment?: string }) {
      return api.post<{ message: string }>(`${baseURL}/${id}/report`, payload);
   },

   reportReasons() {
      return api.get<{ id: string; label: string }[]>("report-reasons");
   },
};
