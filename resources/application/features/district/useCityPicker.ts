import { computed, ref } from "vue";
import { useRouter } from "vue-router";
import DistrictRepo from "@shared/entities/District/DistrictRepo";
import { useCity } from "@shared/entities/District/useCity";
import { useAuth } from "@shared/store/useAuth";
import { t } from "@shared/i18n";

type Counts = Record<number, { ads: number; vitrinas: number }>;

/** Sonlar barcha CityButton'lar uchun umumiy; 1 daqiqa qayta so'ralmaydi */
const counts = ref<Counts | null>(null);
let countsFetchedAt = 0;

/**
 * Shahar tanlash: ro'yxat, sonlar va tanlash. Tanlangan shahar — AuthStore.user.active_district.
 * Shahar o'zgarganini sahifalar `authStore.user?.active_district_id` ni kuzatib biladi.
 */
export function useCityPicker() {
   const authStore = useAuth();
   const cityStore = useCity();
   const router = useRouter();

   const selectedId = computed(() => authStore.user?.active_district_id ?? 0);
   /** Mehmon va "Barcha shaharlar" — butun viloyat */
   const cityName = computed(() => authStore.user?.active_district?.name ?? t("district.region"));

   function totalsFor(id: number) {
      if (!counts.value) return null;
      const all = Object.values(counts.value);
      if (id === 0) {
         return all.reduce((sum, item) => ({ ads: sum.ads + item.ads, vitrinas: sum.vitrinas + item.vitrinas }), { ads: 0, vitrinas: 0 });
      }
      // Butun viloyatga qo'yilganlar har bir shaharda ham ko'rinadi
      const own = counts.value[id] ?? { ads: 0, vitrinas: 0 };
      const region = counts.value[0] ?? { ads: 0, vitrinas: 0 };
      return { ads: own.ads + region.ads, vitrinas: own.vitrinas + region.vitrinas };
   }

   async function prepare() {
      const tasks: Promise<unknown>[] = [];
      if (!cityStore.cities?.length) tasks.push(cityStore.getCities());
      if (!counts.value || Date.now() - countsFetchedAt > 60_000) {
         tasks.push(
            DistrictRepo.counts().then(({ data }) => {
               counts.value = data;
               countsFetchedAt = Date.now();
            }),
         );
      }
      await Promise.allSettled(tasks);
   }

   const saving = ref(false);

   /** true — shahar almashdi */
   async function select(id: number): Promise<boolean> {
      if (id === selectedId.value) return false;
      // Mehmonning shahri saqlanmaydi: avval kirish
      if (!authStore.user) {
         router.push({ name: "login", query: { redirect: router.currentRoute.value.fullPath } });
         return false;
      }
      saving.value = true;
      try {
         await authStore.changeDistrict(id);
         return true;
      } finally {
         saving.value = false;
      }
   }

   return { cities: computed(() => cityStore.cities ?? []), selectedId, cityName, totalsFor, prepare, select, saving };
}
