<template>
   <!-- Lenta: skeletlar → bo'sh holat → kartalar + cheksiz skroll belgisi -->
   <main v-if="loading" class="flex flex-col gap-2.5">
      <ProductCardSkeleton v-for="n in 3" :key="n" />
   </main>

   <main v-else-if="products.length === 0" class="flex flex-col items-center justify-center py-16 text-center text-(--z-muted-text)">
      <div class="size-14 rounded-full bg-(--z-card) border border-(--z-border) flex items-center justify-center mb-3">
         <PackageOpen class="size-6" />
      </div>
      <p class="font-semibold text-[15px] text-(--z-foreground)">{{ $t("feed.empty") }}</p>
      <p class="text-[13px] mt-1 max-w-64">{{ $t("feed.emptyHint") }}</p>
   </main>

   <main v-else class="flex flex-col gap-2.5">
      <ProductCard v-for="product in products" :key="product.id" :product="product" />

      <div :ref="(el) => emit('trigger', el as HTMLElement | null)" class="py-2 flex items-center justify-center min-h-10">
         <div v-if="loadingMore" class="flex items-center gap-2 text-[13px] font-medium text-(--z-muted-text) py-2">
            <span class="size-4 border-2 border-(--z-primary) border-t-transparent rounded-full animate-spin" />
            <span>{{ $t("feed.loadingMore") }}</span>
         </div>
         <div v-else-if="!hasMore" class="text-[12px] text-(--z-muted-text) py-4 text-center select-none">
            {{ $t("feed.end") }}
         </div>
      </div>
   </main>
</template>

<script setup lang="ts">
import { PackageOpen } from "lucide-vue-next";
import ProductCard from "@/features/product/ProductCard.vue";
import ProductCardSkeleton from "@/features/product/ProductCardSkeleton.vue";
import type { IProduct } from "@shared/types";

defineProps<{ products: IProduct[]; loading: boolean; loadingMore: boolean; hasMore: boolean }>();
const emit = defineEmits<{ (e: "trigger", el: HTMLElement | null): void }>();
</script>
