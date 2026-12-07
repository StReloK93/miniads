import { api } from "@shared/composables/useFetch";
import { IDistrict } from "@shared/types";
const baseURL = "districts";

export default {
   index() {
      return api.get<IDistrict[]>(`${baseURL}`);
   },
   /** Shahar bo'yicha faol e'lonlar va vitrinalar soni; "0" — butun viloyatga qo'yilganlar */
   counts() {
      return api.get<Record<number, { ads: number; vitrinas: number }>>(`${baseURL}/counts`);
   },
   // store(product_id: number) {
   //    return api.post<IProduct>(`${baseURL}`, { product_id });
   // },
   // delete(product_id: number) {
   //    return api.delete(`${baseURL}/${product_id}`);
   // },
};
