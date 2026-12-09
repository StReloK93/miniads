<template>
   <NavigationPageDecorator :header-class="['border-b', 'border-(--z-border)']">
      <template #header>
         <aside class="mb-4">
            <div class="flex items-center gap-1 mb-2">
               <PageBackButton :fallback="{ name: 'profile' }" />
               <h1 class="font-bold text-[20px]">{{ $t("common.favorites") }}</h1>
            </div>
            <p class="text-sm text-(--z-muted-text)">
               <template v-if="favorites">{{ $t("favorites.count", favorites.length) }}</template>
               <template v-else>{{ $t("common.loading") }}</template>
            </p>
         </aside>
      </template>
      <template #content>
         <!-- Avval yuklanish (rasmlar ham tayyor bo'lguncha), keyin ro'yxat yoki bo'sh holat -->
         <Transition mode="out-in">
            <main v-if="isLoading || !imagesReady" class="flex flex-col gap-2.5">
               <ProductCardSkeleton v-for="n in 3" :key="n" />
            </main>
            <main v-else-if="favorites?.length" class="flex flex-col gap-2.5">
               <!-- Muddati tugagan / sotilgan e'lon ro'yxatda qoladi: xira, ochilmaydi, yurakcha bilan olib tashlash mumkin -->
               <ProductCard
                  v-for="product in favorites"
                  :key="product.id"
                  :product="product"
                  :inactive="product.is_expired"
                  :linkable="!product.is_expired"
               >
                  <template v-if="product.is_expired" #footer>
                     <p class="mt-2 pt-2 border-t border-(--z-border) inline-flex items-center gap-1 text-xs font-medium text-(--z-muted-text)">
                        <component :is="product.sold_at ? CircleCheck : CircleOff" class="size-3.5" />
                        {{ product.sold_at ? $t("myAds.soldBadge") : $t("listing.expired") }}
                     </p>
                  </template>
               </ProductCard>
            </main>
            <div v-else class="flex flex-col justify-center items-center py-14 text-center">
               <div class="size-14 mb-3 rounded-full grid place-items-center bg-(--z-card) border border-(--z-border)">
                  <Heart class="size-6 text-(--z-muted-text)" />
               </div>
               <h3 class="font-semibold mb-1">{{ $t("favorites.empty") }}</h3>
               <p class="text-sm text-(--z-muted-text) max-w-64">{{ $t("favorites.emptyHint") }}</p>
            </div>
         </Transition>
      </template>
   </NavigationPageDecorator>
</template>

<script setup lang="ts">
import ProductCardSkeleton from "@/features/product/ProductCardSkeleton.vue";
import ProductCard from "@/features/product/ProductCard.vue";
import NavigationPageDecorator from "@/layouts/NavigationPageDecorator.vue";
import PageBackButton from "@/layouts/PageBackButton.vue";
import { preloadImages } from "@shared/modules/helpers";
import { useFetchDecorator } from "@shared/composables/useFetch";
import FavoriteRepo from "@shared/entities/Favorite/FavoriteRepo";
import { IProduct } from "@shared/types";
import { CircleCheck, CircleOff, Heart } from "lucide-vue-next";
import { onMounted, ref } from "vue";

const imagesReady = ref(false);

const { data: favorites, execute: executeLatest, isLoading } = useFetchDecorator<IProduct[]>(FavoriteRepo.index);

onMounted(async () => {
   try {
      await executeLatest();
      // Kartada kichik nusxa ko'rsatiladi — shuni oldindan yuklaymiz
      const images = (favorites.value ?? [])
         .filter((product) => product.images?.length)
         .map((product) => `/storage/${product.images[0].thumb_src || product.images[0].src}`);
      await preloadImages(images);
   } finally {
      imagesReady.value = true;
   }
});
</script>
