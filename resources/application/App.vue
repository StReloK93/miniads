<template>
   <div class="min-h-dvh w-full flex justify-center bg-slate-100 dark:bg-[#070a12]">
      <section
         class="w-full h-dvh overflow-hidden no-scrollbar relative z-ambient sm:max-w-125 sm:border-x sm:border-(--z-border) sm:shadow-2xl"
      >
         <!--
            Pastki qatlam — menyuli sahifalar (lenta, bo'lim, sevimlilar...). E'lon yoki vitrina ustidan ochilganda
            u yashirin holda saqlanadi: "orqaga" bosilganda lenta o'sha joyida, filtr va qidiruv natijasi bilan turadi.
         -->
         <transition :name="animationName">
            <div v-if="listRoute" class="list-layer" :class="{ 'is-covered': isListCovered }" :inert="isListCovered">
               <RouterView :route="listRoute" @vue:mounted="onComponentMounted" />
            </div>
         </transition>

         <!--
            Ustki qatlam — qolgan sahifalar. Layout ichidagilar bitta kalit ostida (o'tishni layout o'zi boshqaradi).
            E'lon/vitrina — manzil bo'yicha: e'londan o'xshash e'longa o'tish yangi sahifa bo'lib ochiladi,
            eski sahifa joyida ma'lumot almashib, pastdan tepaga aylanib qolmaydi.
         -->
         <RouterView v-slot="{ Component, route }">
            <transition :name="animationName" mode="out-in">
               <component
                  :is="Component"
                  v-if="!isListRoute(route)"
                  :key="route.meta.layoutKey ?? route.path"
                  class="page-layer"
                  @vue:mounted="onComponentMounted"
               />
            </transition>
         </RouterView>
         <OnboardingTour />
      </section>
   </div>
</template>

<script setup lang="ts">
import { useFocusedInput } from "@shared/composables/useFocusInput";
import { useRoute, useRouter, type RouteLocationNormalizedLoaded } from "vue-router";

import { computed, nextTick, onMounted, ref, shallowRef, watch } from "vue";
import { useCategory } from "@shared/entities/Category/useCategory";
import { useCity } from "@shared/entities/District/useCity";
import { on, postEvent } from "@tma.js/bridge";
import { goBack, isDetailRoute, runBackHandler } from "@/modules/navigation";
import { useAdminMessages } from "@/features/notifications/useAdminMessages";
import OnboardingTour from "@/features/help/OnboardingTour.vue";
// Administratsiya xabarlari: kirgan foydalanuvchi uchun yuklanadi, menyuda belgi bo'lib turadi
useAdminMessages();
const categoryStore = useCategory();
const cityStore = useCity();
const animationName = ref("");

const router = useRouter();
const route = useRoute();

/* Pastki qatlamda qaysi ro'yxat turibdi. Boshqa sahifalarga (e'lon joylash, kirish) o'tilganda u yopiladi — qaytganda yangilanadi */
const isListRoute = (to: RouteLocationNormalizedLoaded) => to.meta.layoutKey === "nav";
const listRoute = shallowRef<RouteLocationNormalizedLoaded | null>(null);
const isListCovered = computed(() => isDetailRoute(route.name));

watch(
   router.currentRoute,
   (to) => {
      if (isListRoute(to)) listRoute.value = to;
      else if (!isDetailRoute(to.name)) listRoute.value = null;
   },
   { immediate: true },
);

const { hasFocusedInput, focusedElement } = useFocusedInput();
function onComponentMounted() {
   animationName.value = "page-rise";
}

function canPrefetch(): boolean {
   const nav = navigator as Navigator & {
      connection?: {
         saveData?: boolean;
         effectiveType?: "slow-2g" | "2g" | "3g" | "4g";
      };
   };

   return (
      !nav.connection?.saveData && nav.connection?.effectiveType !== "2g" && nav.connection?.effectiveType !== "slow-2g"
   );
}

onMounted(async () => {
   const startupTasks = await Promise.allSettled([categoryStore.getParentCategories(), cityStore.getCities()]);

   startupTasks.forEach((result, index) => {
      if (result.status === "rejected") {
         const taskName = index === 0 ? "parent categories" : "cities";
         console.error(`Unable to load ${taskName} during startup.`, result.reason);
      }
   });

   try {
      await nextTick();
   } finally {
      document.getElementById("loader")?.remove();
   }

   setTimeout(() => {
      if (canPrefetch()) {
         import("@pages/ProfilePage.vue");
         import("@pages/MyAdsPage.vue");
         import("@pages/LoginPage.vue");
         import("@pages/AdsPage.vue");
         import("@pages/VitrinasPage.vue");
         import("@pages/CategoriesPage.vue");
         import("@pages/CategoryIdPage.vue");
         import("@pages/ProductPage.vue");
         import("@pages/Create/SelectCategoryPage.vue");
         import("@pages/FavoritePage.vue");
         import("@/layouts/FullPage.vue");
      }
   }, 1500);

   // ===== BACK BOSILGANDA =====
   on("back_button_pressed", () => {
      if (hasFocusedInput.value) {
         focusedElement.value?.blur();
         return;
      }

      // Ochiq oyna bo'lsa (masalan rasm preview) — avval o'sha yopiladi
      if (runBackHandler()) return;

      if (route.name === "home") {
         postEvent("web_app_close");
      } else {
         goBack(router);
      }
   });
});
</script>
