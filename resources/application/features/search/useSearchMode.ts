import { computed, nextTick, onBeforeUnmount, reactive, ref, type Ref } from "vue";
import { useRoute } from "vue-router";
import { isTMA, postEvent } from "@tma.js/bridge";
import { useProductSearch } from "@/features/search/useProductSearch";
import { pushBackHandler } from "@/modules/navigation";

type SearchBarRef = Ref<{ focus: () => void; blur: () => void } | null>;

/**
 * Sahifa ichidagi qidiruv rejimi (Telegram uslubi): maydon fokus olganda lenta yashirinadi, natijalar chiqadi.
 * Telegram "orqaga" tugmasi avval qidiruvni yopadi. Bosh sahifa va "E'lonlar" sahifasi uchun umumiy.
 * anchor — lenta ichidagi element: skroll konteyneri (NavigationPageDecorator aside) shundan topiladi.
 */
export function useSearchMode(anchor: Ref<HTMLElement | null>, searchBar: SearchBarRef) {
   const route = useRoute();
   const search = reactive(useProductSearch());
   const searching = ref(false);
   const isFilterOpen = ref(false);
   // Qidiruv so'zi bo'lsa — filtr oynasi shu so'rov natijalaridan nechtasi qolishini ko'rsatadi
   const filterCountScope = computed(() => (search.activeSearchText ? { search: search.activeSearchText } : null));

   let feedScrollTop = 0;
   let removeBackHandler: (() => void) | null = null;

   const scrollContainer = () => anchor.value?.closest<HTMLElement>("aside") ?? null;

   function setTelegramBackButton(visible: boolean) {
      if (isTMA()) postEvent("web_app_setup_back_button", { is_visible: visible });
   }

   function enterSearch() {
      if (searching.value) return;
      const container = scrollContainer();
      feedScrollTop = container?.scrollTop ?? 0;
      searching.value = true;
      if (container) container.scrollTop = 0;

      removeBackHandler = pushBackHandler(exitSearch);
      setTelegramBackButton(true);
   }

   function exitSearch() {
      if (!searching.value) return;
      searching.value = false;
      isFilterOpen.value = false;
      search.reset();
      searchBar.value?.blur();

      removeBackHandler?.();
      removeBackHandler = null;
      setTelegramBackButton(route.name !== "home");

      // Lenta qaytgach — avvalgi joyiga
      nextTick(() => {
         const container = scrollContainer();
         if (container) container.scrollTop = feedScrollTop;
      });
   }

   // Bo'sh maydondan fokus ketsa — qidiruvdan chiqamiz (Telegram kabi); yozilgan bo'lsa natijalar qoladi
   function onSearchBlur() {
      setTimeout(() => {
         if (!search.searchText.trim() && !search.activeSearchText && !isFilterOpen.value && searching.value) {
            exitSearch();
         }
      }, 120);
   }

   onBeforeUnmount(() => removeBackHandler?.());

   return { search, searching, isFilterOpen, filterCountScope, enterSearch, exitSearch, onSearchBlur };
}
