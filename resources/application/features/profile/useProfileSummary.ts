import { computed, ref, watch } from "vue";
import ProfileRepo, { type IProfileSummary } from "@shared/entities/Profile/ProfileRepo";
import { useAuth } from "@shared/store/useAuth";

/**
 * Profil xulosasi (statistika, vitrina holati, kuzatuvlar) — bitta umumiy holat:
 * pastki menyudagi qizil nuqta va Profil sahifasi bir xil ma'lumotni ko'radi.
 */
const summary = ref<IProfileSummary | null>(null);
let started = false;
let pending: Promise<void> | null = null;

function load() {
   pending ??= ProfileRepo.show()
      .then(({ data }) => {
         summary.value = data;
      })
      .catch((error) => console.error("Profil ma'lumotlari yuklanmadi.", error))
      .finally(() => (pending = null));
   return pending;
}

export function useProfileSummary() {
   // Kirgan foydalanuvchi aniqlanganda bir marta; chiqsa tozalanadi
   if (!started) {
      started = true;
      const authStore = useAuth();
      watch(
         () => authStore.user?.id,
         (id) => {
            if (id) load();
            else summary.value = null;
         },
         { immediate: true },
      );
   }

   return {
      summary,
      /** 2 kun ichida tugaydigan faol e'lonlar bor */
      hasExpiring: computed(() => (summary.value?.stats.expiring ?? 0) > 0),
      load,
   };
}
