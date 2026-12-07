<template>
   <!-- Bo'lim chiplari: birinchisi "Hammasi · N", faoli qora. Bitta qator, gorizontal suriladi -->
   <nav class="-mx-4 px-4 pb-3 flex gap-2 overflow-x-auto no-scrollbar" :aria-label="$t('categories.title')">
      <button type="button" class="chip" :class="{ 'is-active': model === null }" :aria-pressed="model === null" @click="model = null">
         {{ $t("common.all") }}<template v-if="total"> · {{ total }}</template>
      </button>
      <button
         v-for="category in categories"
         :key="category.id"
         type="button"
         class="chip"
         :class="{ 'is-active': model === category.id }"
         :aria-pressed="model === category.id"
         @click="model = category.id"
      >
         <component :is="icons[category.image]" v-if="icons[category.image]" class="size-4 shrink-0" stroke-width="1.9" />
         {{ category.name }}
         <span v-if="categoryStore.countFor(category.id)" class="opacity-60 tabular-nums">· {{ categoryStore.countFor(category.id) }}</span>
      </button>
   </nav>
</template>

<script setup lang="ts">
import { computed } from "vue";
import iconMap from "@/features/category/icons";
import { useCategory } from "@shared/entities/Category/useCategory";
import type { ICategory } from "@shared/types";

defineProps<{ total?: number | null }>();
const model = defineModel<number | null>({ default: null });

const categoryStore = useCategory();
const icons = iconMap as Record<string, unknown>;
const categories = computed(() => (categoryStore.parentCategories ?? []) as (ICategory & { image: string })[]);
</script>

<style scoped>
.chip {
   display: inline-flex;
   height: 2.5rem;
   flex-shrink: 0;
   align-items: center;
   gap: 0.375rem;
   padding: 0 0.875rem;
   border: 1px solid var(--z-border);
   border-radius: 999px;
   background: var(--z-card);
   font-size: 13px;
   font-weight: 600;
   white-space: nowrap;
   cursor: pointer;
   transition:
      background-color 150ms ease-out,
      color 150ms ease-out,
      transform 150ms ease-out;

   &:active {
      transform: scale(0.97);
   }

   &.is-active {
      border-color: var(--z-primary);
      background: var(--z-primary);
      color: var(--z-primary-foreground);
   }
}
</style>
