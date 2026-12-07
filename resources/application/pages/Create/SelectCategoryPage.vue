<template>
   <section class="h-full flex flex-col min-h-0 overflow-hidden">
      <aside class="shrink-0 pb-3 mb-3 border-b border-(--z-border) -mx-4 px-4">
         <!-- Shapka: "Joylash". Faqat e'lonlar — vitrina Profil va Xizmatlardan; shahar formaning o'zida tanlanadi -->
         <div class="flex items-center justify-between gap-3 min-h-10">
            <div class="flex items-center gap-1 min-w-0">
               <PageBackButton />
               <h1 class="text-[20px] font-bold leading-tight">{{ $t("create.post") }}</h1>
            </div>
         </div>
         <CreateSteps :step="1" class="mt-2.5" />
      </aside>

      <BlockedNotice v-if="authStore.user?.blocked_at" class="flex-1" />
      <template v-else>
         <AiDraftCard class="shrink-0 mb-3" />
         <CategorySelector
            v-if="CategoryStore.parentCategories"
            :activeCategoryId="activeCategoryId"
            :categories="CategoryStore.parentCategories"
            class="flex-1 min-h-0"
            @select-category="selectCategory"
         />
      </template>
   </section>
</template>

<script setup lang="ts">
import PageBackButton from "@/layouts/PageBackButton.vue";
import CategorySelector from "@/features/category/CategorySelector.vue";
import CreateSteps from "@/features/product/CreateSteps.vue";
import BlockedNotice from "@/features/auth/BlockedNotice.vue";
import AiDraftCard from "@/features/product/AiDraftCard.vue";
import { useAiDraft } from "@/features/product/aiDraft";
import { useAuth } from "@shared/store/useAuth";
import { useCategory } from "@shared/entities/Category/useCategory";
import { useRoute, useRouter } from "vue-router";
import { computed, onMounted } from "vue";
import type { ICategory } from "@shared/types";

const route = useRoute();
const router = useRouter();
const aiDraft = useAiDraft();

// Matndan tayyorlangan qoralama bo'lsa (AI bo'limni noto'g'ri tanlagan) — u boshqa bo'limga ham o'tadi
function selectCategory(category: ICategory) {
   router.push({
      name: "create-product",
      params: { categoryId: category.id },
      query: aiDraft.current() ? { ai: "1" } : undefined,
   });
}

const activeCategoryId = computed(() => {
   return route.query.category_id ? Number(route.query.category_id) : null;
});
const CategoryStore = useCategory();
const authStore = useAuth();

onMounted(() => {
   import("@pages/Create/CreateProductPage.vue");
});
</script>
