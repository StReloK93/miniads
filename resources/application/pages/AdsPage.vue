<template>
   <NavigationPageDecorator :header-class="['border-b', 'border-(--z-border)']" @scroll="onScroll">
      <template #header>
         <div class="search-collapse" :class="{ 'is-closed': searching }">
            <div>
               <div class="flex items-center justify-between gap-3 pt-0.5 pb-3">
                  <h1 class="text-[20px] font-bold leading-tight">{{ $t("nav.ads") }}</h1>
                  <CityButton />
               </div>
            </div>
         </div>
         <HomeSearchBar
            ref="searchBar"
            v-model="search.searchText"
            :active="searching"
            :filter-count="search.activeFilterCount"
            :loading="search.isLoading"
            @activate="enterSearch"
            @blur="onSearchBlur"
            @cancel="exitSearch"
            @submit="search.submit()"
            @filters="openFilters"
         />
         <div class="search-collapse" :class="{ 'is-closed': searching }">
            <div>
               <CategoryChips v-model="rootCategoryId" :total="allCount" />
            </div>
         </div>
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

         <div v-show="!searching" ref="feed">
            <ProductFeedList
               :products="products"
               :loading="isLoadingInitial"
               :loading-more="isLoadingMore"
               :has-more="hasMore"
               @trigger="loadMoreTrigger = $event"
            />
         </div>
      </template>
   </NavigationPageDecorator>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import NavigationPageDecorator from "@/layouts/NavigationPageDecorator.vue";
import CityButton from "@/features/district/CityButton.vue";
import HomeSearchBar from "@/features/search/HomeSearchBar.vue";
import SearchResults from "@/features/search/SearchResults.vue";
import ProductFilterDrawer from "@/features/filters/ProductFilterDrawer.vue";
import CategoryChips from "@/features/category/CategoryChips.vue";
import ProductFeedList from "@/features/product/ProductFeedList.vue";
import { useSearchMode } from "@/features/search/useSearchMode";
import { useProductFeed } from "@/features/product/useProductFeed";
import { useCategory } from "@shared/entities/Category/useCategory";
import { useAuth } from "@shared/store/useAuth";

const route = useRoute();
const router = useRouter();
const authStore = useAuth();
const categoryStore = useCategory();

/* ----- Bo'lim chiplari: ?category=<root id> (bosh sahifadagi "Taksi" shu yerga olib keladi) ----- */

const rootCategoryId = ref<number | null>(route.query.category ? Number(route.query.category) : null);
const allCount = computed(() => (categoryStore.counts ? Object.values(categoryStore.counts).reduce((sum, n) => sum + n, 0) : null));

const params = computed(() => (rootCategoryId.value ? { root_category_id: rootCategoryId.value } : {}));
const { products, hasMore, isLoadingInitial, isLoadingMore, loadMoreTrigger, load, onScroll: onFeedScroll } = useProductFeed(params);

watch(rootCategoryId, (id) => {
   router.replace({ query: { ...route.query, category: id ?? undefined } });
   load(true);
});

/* ----- Qidiruv ----- */

const feed = ref<HTMLElement | null>(null);
const searchBar = ref<InstanceType<typeof HomeSearchBar> | null>(null);
const { search, searching, isFilterOpen, filterCountScope, enterSearch, exitSearch, onSearchBlur } = useSearchMode(feed, searchBar);

function openFilters() {
   enterSearch();
   isFilterOpen.value = true;
}

function onScroll(event: Event) {
   if (!searching.value) onFeedScroll(event);
}

// Shahar almashsa — lenta va bo'limlardagi sonlar yangi shahar bo'yicha
watch(
   () => authStore.user?.active_district_id,
   () => {
      load(true);
      categoryStore.getCounts().catch((error) => console.error("Category counts failed.", error));
   },
);

onMounted(() => {
   load(true);
   categoryStore.getCounts().catch((error) => console.error("Category counts failed.", error));
});
</script>

<style scoped>
.search-collapse {
   display: grid;
   grid-template-rows: 1fr;
   transition:
      grid-template-rows 0.25s ease-out,
      opacity 0.2s ease-out;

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
</style>
