import { api } from "@shared/composables/useFetch";
import type { IVitrina, IVitrinaItem, IVitrinaSection, IVitrinaStats, VitrinaType } from "@shared/types";

const multipart = { headers: { "Content-Type": "multipart/form-data" } };

export default {
   /**
    * Tasdiqlanganlar; city_id — shu shahar va butun viloyat, type — turi bo'yicha.
    * strip — bosh sahifa qatori: 12 ta, kunlik aralashtirilgan
    */
   index(params?: { city_id?: number | null; type?: VitrinaType | null; strip?: boolean }) {
      const query = Object.fromEntries(
         Object.entries(params ?? {})
            .filter(([, value]) => value)
            .map(([key, value]) => [key, value === true ? 1 : value]),
      );
      return api.get<IVitrina[]>("vitrinas", { params: query });
   },
   show(slug: string | number) {
      return api.get<IVitrina>(`vitrinas/${slug}`);
   },
   /** Qidiruvdagi "Vitrinalardan" bloki; city_id — shu shahar va butun viloyat */
   searchItems(search: string, cityId?: number | null) {
      return api.get<IVitrinaItem[]>("vitrina-items/search", {
         params: cityId ? { search, city_id: cityId } : { search },
      });
   },

   /* ----- O'z vitrinalarim (max tagacha) ----- */
   mineList() {
      return api.get<{ vitrinas: IVitrina[]; max: number }>("my-vitrinas");
   },
   mine(vitrinaId: number) {
      return api.get<IVitrina>(`my-vitrinas/${vitrinaId}`);
   },
   /** vitrinaId bo'lmasa — yangi vitrina (chegaradan oshsa 422) */
   save(form: FormData, vitrinaId?: number | null) {
      return api.post<IVitrina>(vitrinaId ? `my-vitrinas/${vitrinaId}` : "my-vitrinas", form, multipart);
   },
   /** O'z vitrinasini butunlay o'chirish (mahsulotlar va rasmlar bilan) */
   destroy(vitrinaId: number) {
      return api.delete(`my-vitrinas/${vitrinaId}`);
   },
   storeSection(vitrinaId: number, name: string) {
      return api.post<IVitrinaSection>(`my-vitrinas/${vitrinaId}/sections`, { name });
   },
   updateSection(vitrinaId: number, id: number, name: string) {
      return api.patch<IVitrinaSection>(`my-vitrinas/${vitrinaId}/sections/${id}`, { name });
   },
   deleteSection(vitrinaId: number, id: number) {
      return api.delete(`my-vitrinas/${vitrinaId}/sections/${id}`);
   },
   /** id bo'lsa — tahrirlash (POST + multipart: fayllar PUT'da o'qilmaydi) */
   saveItem(vitrinaId: number, form: FormData, id?: number) {
      return api.post<IVitrinaItem>(`my-vitrinas/${vitrinaId}/items${id ? `/${id}` : ""}`, form, multipart);
   },
   deleteItem(vitrinaId: number, id: number) {
      return api.delete(`my-vitrinas/${vitrinaId}/items/${id}`);
   },
   /** Mahsulotlar tartibi: barcha id'lar yangi tartibda */
   orderItems(vitrinaId: number, ids: number[]) {
      return api.post<{ id: number; position: number }[]>(`my-vitrinas/${vitrinaId}/items/order`, { ids });
   },
   stats(vitrinaId: number) {
      return api.get<IVitrinaStats>(`my-vitrinas/${vitrinaId}/stats`);
   },
};
