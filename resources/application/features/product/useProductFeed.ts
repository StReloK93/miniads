import { nextTick, onBeforeUnmount, ref, watch, type Ref } from "vue";
import ProductRepo from "@shared/entities/Product/ProductRepo";
import type { IProduct } from "@shared/types";

/**
 * Cheksiz lenta (bosh sahifa va "E'lonlar"): sahifalab yuklash, takrorlarni tashlash,
 * pastdagi belgi ko'ringanda keyingi sahifa. params — qo'shimcha filtrlar (masalan root_category_id).
 */
export function useProductFeed(params: Ref<Record<string, unknown>> = ref({}), perPage = 12) {
   const products = ref<IProduct[]>([]);
   const total = ref<number | null>(null);
   const page = ref(1);
   const hasMore = ref(true);
   const isLoadingInitial = ref(true);
   const isLoadingMore = ref(false);
   const loadMoreTrigger = ref<HTMLElement | null>(null);

   let observer: IntersectionObserver | null = null;
   let requestId = 0;

   async function load(reset = false) {
      if (reset) {
         page.value = 1;
         hasMore.value = true;
         isLoadingInitial.value = true;
      } else {
         if (isLoadingMore.value || !hasMore.value || isLoadingInitial.value) return;
         isLoadingMore.value = true;
      }

      const current = ++requestId;
      try {
         const { data } = await ProductRepo.feed(page.value, perPage, params.value);
         // Filtr almashib, eski javob kechikib kelsa — tashlab yuboramiz
         if (current !== requestId) return;
         const items = data.data || [];

         if (reset) {
            products.value = items;
         } else {
            const existing = new Set(products.value.map((product) => product.id));
            products.value = [...products.value, ...items.filter((product) => !existing.has(product.id))];
         }

         total.value = data.total ?? null;
         hasMore.value = data.current_page < data.last_page;
         if (hasMore.value) page.value += 1;
      } catch (error) {
         console.error("E'lonlarni yuklashda xatolik:", error);
      } finally {
         if (current === requestId) {
            isLoadingInitial.value = false;
            isLoadingMore.value = false;
            await nextTick();
            observe();
         }
      }
   }

   function observe() {
      observer?.disconnect();
      if (!loadMoreTrigger.value) return;
      observer = new IntersectionObserver(
         (entries) => {
            if (entries[0]?.isIntersecting) load(false);
         },
         { rootMargin: "300px" },
      );
      observer.observe(loadMoreTrigger.value);
   }

   /** Skroll konteyneri hodisasi: pastga 350px qolganda keyingi sahifa (kuzatuvchiga zaxira) */
   function onScroll(event: Event) {
      const target = event.target as HTMLElement | null;
      if (!target) return;
      const distanceToBottom = target.scrollHeight - target.scrollTop - target.clientHeight;
      if (distanceToBottom < 350) load(false);
   }

   watch(loadMoreTrigger, (el) => el && observe());

   onBeforeUnmount(() => {
      observer?.disconnect();
      observer = null;
   });

   return { products, total, hasMore, isLoadingInitial, isLoadingMore, loadMoreTrigger, load, onScroll };
}
