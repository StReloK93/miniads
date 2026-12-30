import { ref, watch, type Ref } from "vue";
import { useRoute, useRouter } from "vue-router";

/**
 * Ro'yxat filtrlari URL'da yashaydi: sahifa yangilansa, orqaga qaytilsa yoki boshqa sahifadan
 * tayyor havola bilan kelinsa — o'sha filtr turadi. Standart qiymat URL'ga yozilmaydi.
 * `allowed` — URL'dan kelgan noto'g'ri qiymatni o'tkazmaslik uchun.
 */
export function useUrlFilters<K extends string>(
   defaults: Record<K, string>,
   allowed: Partial<Record<K, (value: string) => boolean>> = {},
) {
   const route = useRoute();
   const router = useRouter();
   const page = route.name;
   const keys = Object.keys(defaults) as K[];

   function read(): Record<K, string> {
      const values = { ...defaults };
      for (const key of keys) {
         const value = route.query[key];
         if (typeof value === "string" && value && (allowed[key]?.(value) ?? true)) values[key] = value;
      }
      return values;
   }

   const filters = ref(read()) as Ref<Record<K, string>>;

   function set(changes: Partial<Record<K, string>>) {
      const next = { ...filters.value, ...changes };
      const query = Object.fromEntries(keys.map((key) => [key, next[key] === defaults[key] ? undefined : next[key]]));
      return router.replace({ query: { ...route.query, open: undefined, ...query } });
   }

   watch(
      () => route.query,
      () => {
         // Boshqa sahifaga o'tilayotganda query ham o'zgaradi — ro'yxat bekorga qayta yuklanmasin
         if (route.name !== page) return;
         const next = read();
         if (keys.some((key) => next[key] !== filters.value[key])) filters.value = next;
      },
   );

   const isSet = (key: K) => filters.value[key] !== defaults[key];

   return { filters, set, isSet, reset: () => set(defaults) };
}
