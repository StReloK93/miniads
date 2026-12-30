<template>
   <NavigationPageDecorator :header-class="['border-b', 'border-(--z-border)']" @scroll="onScroll">
      <template #header>
         <!-- Qidiruv rejimida sarlavha va shaharlar yig'iladi, maydon tepaga "suzib" chiqadi -->
         <div class="home-collapse" :class="{ 'is-closed': searching }">
            <div>
               <div class="flex items-center justify-between gap-3 pb-3">
                  <h1 class="text-[20px] font-bold leading-tight truncate">{{ $t("home.title") }}</h1>
                  <RouterLink
                     :to="{ name: 'help' }"
                     class="size-10 shrink-0 rounded-full border border-(--z-border) bg-(--z-card) grid place-items-center text-(--z-muted-text) active:bg-(--z-muted)"
                     :aria-label="$t('help.title')"
                  >
                     <CircleHelp class="size-5" />
                  </RouterLink>
               </div>
               <CityChips />
            </div>
         </div>
         <HomeSearchBar
            ref="searchBar"
            v-model="search.searchText"
            :active="searching"
            :filter-count="search.activeFilterCount"
            :loading="search.isLoading"
            :placeholder="$t('home.searchPlaceholder')"
            @activate="enterSearch"
            @blur="onSearchBlur"
            @cancel="exitSearch"
            @submit="search.submit()"
            @filters="openFilters"
         />
      </template>

      <template #content>
         <ProductFilterDrawer
            v-model="search.filters"
            :open="isFilterOpen"
            with-category
            :count-scope="filterCountScope"
            @close="isFilterOpen = false"
         />

         <Transition name="search-swap">
            <SearchResults v-if="searching" :search="search" />
         </Transition>

         <!-- Lenta qidiruv paytida yashiriladi (v-show): qaytganda qayta yuklanmaydi, joyi saqlanadi -->
         <Transition name="feed-return">
            <div v-show="!searching" ref="feed" class="flex flex-col gap-6">
               <!-- Bir qator: bazadagi 5 ta bo'lim va oxirida "Hammasi" -->
               <nav class="grid grid-cols-6 gap-1" :aria-label="$t('categories.title')">
                  <RouterLink v-for="category in quickCategories" :key="category.id" :to="categoryLink(category)" class="quick-link">
                     <span class="quick-icon"><component :is="icons[category.image]" class="size-5.5" stroke-width="1.8" /></span>
                     <span class="w-full truncate text-center text-[11px] font-medium leading-tight">{{ category.name }}</span>
                  </RouterLink>
                  <RouterLink :to="{ name: 'categories' }" class="quick-link">
                     <span class="quick-icon"><LayoutGrid class="size-5.5" stroke-width="1.8" /></span>
                     <span class="w-full truncate text-center text-[11px] font-medium leading-tight">{{ $t("common.all") }}</span>
                  </RouterLink>
               </nav>

               <!-- Shahar xizmatlari: 3 ta, bitta kartada -->
               <section v-if="vitrinas === null || vitrinas.length">
                  <SectionHeader :title="$t('home.services', { city: cityName })" :to="{ name: 'vitrinas' }" :count="vitrinas?.length" />
                  <div v-if="vitrinas" class="card divide-y divide-(--z-border)">
                     <VitrinaRow v-for="vitrina in vitrinas.slice(0, 3)" :key="vitrina.id" :vitrina="vitrina" />
                  </div>
                  <div v-else class="card divide-y divide-(--z-border)">
                     <VitrinaRowSkeleton v-for="n in 3" :key="n" />
                  </div>
               </section>

               <!-- Qatnovlar: bo'lsa — ingichka qator -->
               <RouterLink v-if="trips?.count" :to="{ name: 'ads', query: { category: trips.category_id } }" class="trips-line">
                  <CarTaxiFront class="size-5 shrink-0 text-(--z-muted-text)" />
                  <span class="min-w-0 grow">
                     <span class="block text-[14px] font-semibold">{{ $t("home.tripsToday", { n: trips.count }, trips.count) }}</span>
                     <span v-if="tripText" class="block text-[12px] text-(--z-muted-text) truncate">{{ tripText }}</span>
                  </span>
                  <ChevronRight class="size-4 shrink-0 text-(--z-muted-text)" />
               </RouterLink>

               <section>
                  <SectionHeader :title="$t('home.ads', { city: cityName })" :to="{ name: 'ads' }" :count="total" />
                  <ProductFeedList
                     :products="products"
                     :loading="isLoadingInitial"
                     :loading-more="isLoadingMore"
                     :has-more="hasMore"
                     @trigger="loadMoreTrigger = $event"
                  />
               </section>
            </div>
         </Transition>
      </template>
   </NavigationPageDecorator>
</template>

<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { CarTaxiFront, ChevronRight, CircleHelp, LayoutGrid } from "lucide-vue-next";
import icons from "@/features/category/icons";
import NavigationPageDecorator from "@/layouts/NavigationPageDecorator.vue";
import HomeSearchBar from "@/features/search/HomeSearchBar.vue";
import SearchResults from "@/features/search/SearchResults.vue";
import ProductFilterDrawer from "@/features/filters/ProductFilterDrawer.vue";
import ProductFeedList from "@/features/product/ProductFeedList.vue";
import CityChips from "@/features/district/CityChips.vue";
import SectionHeader from "@/features/home/SectionHeader.vue";
import VitrinaRow from "@/features/vitrina/VitrinaRow.vue";
import VitrinaRowSkeleton from "@/features/vitrina/VitrinaRowSkeleton.vue";
import { useOnboardingTour } from "@/features/help/useOnboardingTour";
import { useSearchMode } from "@/features/search/useSearchMode";
import { useProductFeed } from "@/features/product/useProductFeed";
import { useCityPicker } from "@/features/district/useCityPicker";
import { emptyFilters } from "@/features/filters/listFilters";
import { savedSearchRoute } from "@/features/notifications/useSavedSearches";
import ProductRepo, { type ITripsSummary } from "@shared/entities/Product/ProductRepo";
import ProfileRepo from "@shared/entities/Profile/ProfileRepo";
import VitrinaRepo from "@shared/entities/Vitrina/VitrinaRepo";
import { useCategory } from "@shared/entities/Category/useCategory";
import { useAuth } from "@shared/store/useAuth";
import type { ICategory, IVitrina } from "@shared/types";

// Birinchi kirishda: ilova qanday ishlashi haqida 3 ta slayd
useOnboardingTour().openIfNew();

const route = useRoute();
const router = useRouter();
const authStore = useAuth();
const categoryStore = useCategory();
const { cityName } = useCityPicker();

/* ================= QIDIRUV ================= */

const feed = ref<HTMLElement | null>(null);
const searchBar = ref<InstanceType<typeof HomeSearchBar> | null>(null);
const { search, searching, isFilterOpen, filterCountScope, enterSearch, exitSearch, onSearchBlur } = useSearchMode(feed, searchBar);

function openFilters() {
   enterSearch();
   isFilterOpen.value = true;
}

/* ================= LENTA ================= */

const { products, total, hasMore, isLoadingInitial, isLoadingMore, loadMoreTrigger, load, onScroll: onFeedScroll } = useProductFeed();

function onScroll(event: Event) {
   // Qidiruv natijalarini varaqlaganda lenta yuklanmasin
   if (!searching.value) onFeedScroll(event);
}

/* ================= XIZMATLAR VA QATNOVLAR ================= */

const vitrinas = ref<IVitrina[] | null>(null);
const trips = ref<ITripsSummary | null>(null);

async function loadVitrinas() {
   try {
      const { data } = await VitrinaRepo.index({ city_id: authStore.user?.active_district_id });
      vitrinas.value = data;
   } catch (error) {
      vitrinas.value = [];
      console.error("Xizmatlar yuklanmadi.", error);
   }
}

async function loadTrips() {
   try {
      trips.value = (await ProductRepo.trips()).data;
   } catch {
      trips.value = null;
   }
}

const tripText = computed(() => {
   const latest = trips.value?.latest;
   if (!latest?.from && !latest?.to) return "";
   const route = [latest.from, latest.to].filter(Boolean).join(" → ");
   return latest.time ? `${latest.time} · ${route}` : route;
});

/* Tezkor bo'limlar: admin tartibidagi birinchi 5 ta ota bo'lim, oxirida "Hammasi" */
const quickCategories = computed(() => (categoryStore.parentCategories ?? []).slice(0, 5) as ICategory[]);
const categoryLink = (category: ICategory) =>
   category.is_page ? { name: "category", params: { id: category.id } } : { name: "categories", query: { category_id: category.id } };

function loadAll() {
   load(true);
   loadVitrinas();
   loadTrips();
   categoryStore.getCounts().catch((error) => console.error("Category counts failed.", error));
}

// Shahar almashsa — hammasi yangi shahar bo'yicha
watch(() => authStore.user?.active_district_id, loadAll);

/** Bot xabaridagi "Hammasini ko'rish" (startapp=ss_ID): kuzatuvni so'rovi va filtrlari bilan ochadi */
async function openSavedSearch(id: string) {
   try {
      const { data } = await ProfileRepo.savedSearch(id);
      // So'zsiz kuzatuv — bo'lim sahifasida, o'z filtrlari bilan
      if (!data.query) {
         router.replace(savedSearchRoute(data));
         return;
      }
      enterSearch();
      search.filters = { ...emptyFilters(), ...(data.filters ?? {}) };
      search.pick(data.query);
   } catch (error) {
      console.error("Kuzatuvni ochib bo'lmadi.", error);
   }
}

/** ?saved=ID va ?search=1: sahifa e'lon ostida saqlanib turganda ham kelishi mumkin — faqat ochilishda emas */
function handleQuery() {
   if (route.name !== "home") return;
   if (route.query.saved) {
      const id = String(route.query.saved);
      router.replace({ name: "home" });
      openSavedSearch(id);
   } else if (route.query.search) {
      // Eski /search havolasi (bot, tarix) bosh sahifaning qidiruv rejimini ochadi
      router.replace({ name: "home" });
      nextTick(() => searchBar.value?.focus());
   }
}

watch(() => route.fullPath, handleQuery);
onMounted(() => {
   loadAll();
   handleQuery();
});
</script>

<style scoped>
/*
   Balandlikni silliq yig'ish: grid-template-rows 1fr → 0fr (aniq balandlik bilmasdan).
   Ichidagi element overflow:hidden bo'lishi shart.
*/
.home-collapse {
   display: grid;
   grid-template-rows: 1fr;
   transition:
      grid-template-rows 0.25s ease-out,
      opacity 0.2s ease-out;

   /* -mx-4/px-4: ichidagi chiplar qatori ekran chetigacha cho'zilishi qirqilmasin */
   > div {
      min-height: 0;
      overflow: hidden;
      margin: 0 -1rem;
      padding: 0 1rem;
   }

   &.is-closed {
      grid-template-rows: 0fr;
      opacity: 0;
      pointer-events: none;
   }
}

.card {
   overflow: hidden;
   border: 1px solid var(--z-border);
   border-radius: 16px;
   background: var(--z-card);
}

.quick-link {
   display: flex;
   min-width: 0;
   flex-direction: column;
   align-items: center;
   gap: 0.375rem;
   padding: 0.25rem 0;
   border-radius: 12px;
   transition: transform 150ms ease-out;

   &:active {
      transform: scale(0.95);
   }
}

.quick-icon {
   display: grid;
   width: 3rem;
   height: 3rem;
   place-items: center;
   border: 1px solid var(--z-border);
   border-radius: 14px;
   background: var(--z-card);
   color: var(--z-muted-text);
}

.trips-line {
   display: flex;
   min-height: 3.5rem;
   align-items: center;
   gap: 0.75rem;
   padding: 0.5rem 0.875rem;
   border: 1px solid var(--z-border);
   border-radius: 14px;
   background: var(--z-card);
   transition: background-color 150ms ease-out;

   &:active {
      background: var(--z-muted);
   }
}

/* Qidiruv natijalari: kirishda yumshoq; chiqishda tez va joy band qilmaydi */
.search-swap-enter-active {
   transition:
      opacity 0.22s ease-out,
      transform 0.22s ease-out;
}
.search-swap-leave-active {
   position: absolute;
   inset: 0 1rem auto;
   transition: opacity 0.12s ease-in;
}
.search-swap-enter-from {
   opacity: 0;
   transform: translateY(8px);
}
.search-swap-leave-to {
   opacity: 0;
}

/* Lenta qaytishi: natijalar so'ngach pastdan ko'tariladi; ketishi esa darhol */
.feed-return-enter-active {
   transition:
      opacity 0.25s ease-out 0.08s,
      transform 0.25s ease-out 0.08s;
}
.feed-return-enter-from {
   opacity: 0;
   transform: translateY(14px);
}
.feed-return-leave-active {
   transition: none;
}

@media (prefers-reduced-motion: reduce) {
   .home-collapse {
      transition: opacity 0.15s ease;
   }

   .search-swap-enter-from,
   .feed-return-enter-from {
      transform: none;
   }
}
</style>
