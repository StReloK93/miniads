<template>
   <!--
      Tugagan, sotilgan yoki o'chirilgan e'lon. Kanaldagi eski postlardan shu yerga ko'p kelinadi:
      odam izlagan narsasini shu bo'limdagi boshqa e'lonlardan topsin yoki chiqishini kuzatib qo'ysin.
   -->
   <aside class="min-h-0 grow overflow-y-auto no-scrollbar px-4 pb-4">
      <PageBackButton />

      <div class="flex flex-col items-center px-2 pt-8 text-center">
         <div class="mb-3 grid size-14 place-items-center rounded-full border border-(--z-border) bg-(--z-card) text-(--z-muted-text)">
            <CircleOff class="size-6" />
         </div>
         <h1 class="mb-1 text-lg font-bold">{{ $t(info?.is_expired ? "product.unavailable" : "product.notFound") }}</h1>
         <p class="max-w-72 text-sm leading-relaxed text-(--z-muted-text)">
            {{ $t(info?.category ? "product.unavailableHint" : "product.notFoundHint") }}
         </p>
         <WatchSearchButton v-if="info?.category" class="mt-4" variant="cta" :filters="watchFilters" :subject="watchSubject" />
      </div>

      <section v-if="info?.similar_products?.length" class="mt-8">
         <SectionHeader
            :title="$t('product.similar')"
            :to="info.category ? { name: 'category', params: { id: info.category.id } } : undefined"
         />
         <div class="flex flex-col gap-2.5">
            <ProductCard v-for="item in info.similar_products" :key="item.id" :product="item" />
         </div>
      </section>

      <div class="mt-6 flex flex-col gap-2.5">
         <BaseButton severity="secondary" class="w-full" @click="router.push({ name: 'search' })">
            <template #icon><Search class="size-4" /></template>
            {{ $t("product.searchOther") }}
         </BaseButton>
         <BaseButton severity="secondary" class="w-full" @click="router.push({ name: 'home' })">
            <template #icon><Home class="size-4" /></template>
            {{ $t("common.home") }}
         </BaseButton>
      </div>
   </aside>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { useRouter } from "vue-router";
import { CircleOff, Home, Search } from "lucide-vue-next";
import BaseButton from "@shared/ui/BaseButton.vue";
import SectionHeader from "@/features/home/SectionHeader.vue";
import PageBackButton from "@/layouts/PageBackButton.vue";
import ProductCard from "@/features/product/ProductCard.vue";
import WatchSearchButton from "@/features/notifications/WatchSearchButton.vue";
import type { ListFilters } from "@/features/filters/listFilters";
import { categoryPathLabel } from "@shared/modules/helpers";
import { useAuth } from "@shared/store/useAuth";
import type { IProductUnavailable } from "@shared/types";

const props = defineProps<{ info?: IProductUnavailable }>();
const router = useRouter();
const authStore = useAuth();

// O'xshash e'lonlar kabi: shu bo'lim va foydalanuvchi tanlagan shahar
const watchFilters = computed<ListFilters>(() => ({
   category_id: props.info?.category?.id,
   city_id: authStore.user?.active_district_id ?? null,
}));
const watchSubject = computed(() => categoryPathLabel(props.info?.category));
</script>
