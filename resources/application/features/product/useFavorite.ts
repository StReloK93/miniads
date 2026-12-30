import { computed, reactive, ref } from "vue";
import FavoriteRepo from "@shared/entities/Favorite/FavoriteRepo";
import { requireAuth } from "@/features/auth/requireAuth";
import { useBotAccess } from "@/features/notifications/useBotAccess";
import type { IProduct } from "@shared/types";

// Ilova ochiqligida bosilgan yurakchalar. Bitta e'lon lentada ham, o'z sahifasida ham ko'rinadi —
// birida bosilsa, ikkinchisida ham o'zgarsin
const changed = reactive(new Map<number, boolean>());

/** Sevimli tugmasi: kartada va e'lon sahifasida bir xil ishlaydi */
export function useFavorite(product: () => IProduct | null | undefined) {
   const { suggestWriteAccess } = useBotAccess();
   const isBusy = ref(false);

   const isFavorite = computed(() => {
      const item = product();
      return item ? (changed.get(item.id) ?? Boolean(item.is_favorite)) : false;
   });

   async function toggle() {
      const item = product();
      if (!item || isBusy.value || !requireAuth()) return;

      const next = !isFavorite.value;
      isBusy.value = true;
      try {
         await (next ? FavoriteRepo.store(item.id) : FavoriteRepo.delete(item.id));
         changed.set(item.id, next);
      } finally {
         isBusy.value = false;
      }

      // Sevimli e'lon narxi tushsa bot xabar beradi — buning uchun ruxsat kerak
      if (next) suggestWriteAccess();
   }

   return { isFavorite, isBusy, toggle };
}
