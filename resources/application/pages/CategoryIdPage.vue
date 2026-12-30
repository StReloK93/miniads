<template>
   <NavigationPageDecorator :header-class="['border-b', 'border-(--z-border)']">
      <template #header>
         <h3 class="font-bold text-xl">{{ category?.name ?? "" }}</h3>
         <p class="mt-1 mb-3 text-sm text-(--z-muted-text) truncate">
            <span v-for="(item, index) in breadcrumb" :key="item.id">
               <ChevronRight v-if="index" class="size-3 inline" /> {{ item.name }}
            </span>
         </p>
         <FilterBar
            class="pb-3"
            :filters="filters"
            :total="isLoading ? undefined : category?.products.length"
            @open="isFilterOpen = true"
         >
            <WatchSearchButton v-if="category" variant="bar" :filters="watchFilters" :subject="watchSubject" />
         </FilterBar>
      </template>

      <template #content>
         <!-- Shu bo'limning o'z parametrlari bilan: avtoda yil/probeg, uyda xona/maydon... -->
         <ProductFilterDrawer
            v-model="filters"
            :open="isFilterOpen"
            :parameters="category?.parameters ?? []"
            :with-price="category?.with_price !== false"
            :count-scope="countScope"
            @close="isFilterOpen = false"
         />

         <main v-if="isLoading && !category?.products?.length" class="flex flex-col gap-2.5">
            <ProductCardSkeleton v-for="n in 4" :key="n" />
         </main>

         <main v-else-if="category?.products.length" class="flex flex-col gap-2.5" :class="{ 'opacity-60': isLoading }">
            <ProductCard v-for="product in category.products" :key="product.id" :product />
         </main>

         <main v-else class="py-16 flex flex-col items-center text-center">
            <h3 class="text-base font-semibold mb-1">{{ $t("common.notFound") }}</h3>
            <p class="text-sm text-(--z-muted-text) max-w-64">
               {{ activeCount ? $t("categories.noFiltered") : $t("categories.emptyHint") }}
            </p>
            <!-- Bo'sh bo'lim — kuzatuv taklif qilish uchun eng to'g'ri joy -->
            <WatchSearchButton v-if="category" class="mt-4" variant="cta" :filters="watchFilters" :subject="watchSubject" />
            <BaseButton
               v-if="activeCount"
               severity="secondary"
               size="sm"
               class="mt-3"
               @click="filters = emptyFilters()"
            >
               {{ $t("filters.reset") }}
            </BaseButton>
         </main>
      </template>
   </NavigationPageDecorator>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { ChevronRight } from "lucide-vue-next";
import { buildBreadcrumb, categoryPathLabel } from "@shared/modules/helpers";
import ProductCard from "@/features/product/ProductCard.vue";
import ProductCardSkeleton from "@/features/product/ProductCardSkeleton.vue";
import FilterBar from "@/features/filters/FilterBar.vue";
import ProductFilterDrawer from "@/features/filters/ProductFilterDrawer.vue";
import { countActiveFilters, emptyFilters, toQueryParams, type ListFilters } from "@/features/filters/listFilters";
import WatchSearchButton from "@/features/notifications/WatchSearchButton.vue";
import CategoryRepo from "@shared/entities/Category/CategoryRepo";
import ProfileRepo from "@shared/entities/Profile/ProfileRepo";
import { useFetchDecorator } from "@shared/composables/useFetch";
import { ICategory } from "@shared/types";
import NavigationPageDecorator from "@/layouts/NavigationPageDecorator.vue";
import BaseButton from "@shared/ui/BaseButton.vue";
import { useAuth } from "@shared/store/useAuth";

const props = defineProps<{ id: string }>();
const route = useRoute();
const { data: category, execute, isLoading } = useFetchDecorator<ICategory>(CategoryRepo.products);

// Foydalanuvchi tanlagan shahar filtrda oldindan turadi (nishonda ko'rinadi, xohlasa olib tashlaydi)
const filters = ref<ListFilters>({ ...emptyFilters(), city_id: useAuth().user?.active_district_id ?? null });
const isFilterOpen = ref(false);
const activeCount = computed(() => countActiveFilters(filters.value));
const breadcrumb = computed(() => buildBreadcrumb(category.value));
// Filtr oynasi shu bo'lim ichida nechta e'lon qolishini sanaydi
const countScope = computed(() => ({ category_id: Number(props.id) }));
// Kuzatuv: shu bo'lim va hozir tanlangan filtrlar; nomi — "Uy-joy · Ijara"
const watchFilters = computed<ListFilters>(() => ({ ...filters.value, category_id: Number(props.id) }));
const watchSubject = computed(() => categoryPathLabel(category.value));

function load() {
   return execute(props.id, toQueryParams(filters.value));
}

/** Saqlangan kuzatuv (?saved=ID) o'z filtrlari bilan ochiladi; true — filtrlar qo'yildi */
async function applySavedSearch(id: string): Promise<boolean> {
   try {
      const { data } = await ProfileRepo.savedSearch(id);
      const { category_id: _category, ...saved } = (data.filters ?? {}) as ListFilters;
      filters.value = { ...emptyFilters(), ...saved };
      return true;
   } catch (error) {
      console.error("Kuzatuvni ochib bo'lmadi.", error);
      return false;
   }
}

watch(filters, load, { deep: true });
onMounted(async () => {
   // Kuzatuv filtrlari qo'yilsa, ro'yxatni watch(filters) yuklaydi
   if (route.query.saved && (await applySavedSearch(String(route.query.saved)))) return;
   load();
});
</script>
