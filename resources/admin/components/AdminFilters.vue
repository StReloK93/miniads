<template>
   <div class="adm-filters">
      <label class="adm-search">
         <Search class="size-4" aria-hidden="true" />
         <input v-model="draft" type="search" enterkeyhint="search" :placeholder="placeholder" @keydown.enter.prevent="commit" />
      </label>
      <button type="button" class="adm-filter-btn" :aria-expanded="open" @click="open = true">
         <SlidersHorizontal class="size-4" aria-hidden="true" />Filtr
      </button>
   </div>

   <!-- Yoqilgan filtrlar doim ko'rinib turadi: bosilsa olib tashlanadi -->
   <div v-if="tags.length" class="adm-tags">
      <button v-for="tag in tags" :key="tag.key" type="button" class="adm-tag" :aria-label="`${tag.label}: olib tashlash`" @click="emit('remove', tag.key)">
         {{ tag.label }}<X class="size-3.5" aria-hidden="true" />
      </button>
   </div>

   <AdminSheet :open="open" title="Filtr" @close="open = false">
      <slot />
      <template #actions>
         <BaseButton severity="secondary" :disabled="!tags.length" @click="emit('clear')">Tozalash</BaseButton>
         <BaseButton @click="open = false">{{ total === undefined ? "Ko'rsatish" : `${num(total)} tasini ko'rsatish` }}</BaseButton>
      </template>
   </AdminSheet>
</template>

<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from "vue";
import { Search, SlidersHorizontal, X } from "lucide-vue-next";
import AdminSheet from "@admin/components/AdminSheet.vue";
import BaseButton from "@shared/ui/BaseButton.vue";
import { num } from "@admin/modules/format";

/** Ro'yxat tepasi: qidiruv (yozish to'xtashi bilan ishlaydi) va barcha filtrlar bitta tugma ichida */
const props = defineProps<{
   search: string;
   placeholder: string;
   tags: { key: string; label: string }[];
   total?: number;
}>();
const emit = defineEmits<{
   (e: "update:search", value: string): void;
   (e: "remove", key: string): void;
   (e: "clear"): void;
}>();

const SEARCH_DELAY_MS = 400;
const open = ref(false);
const draft = ref(props.search);
let timer: ReturnType<typeof setTimeout> | undefined;

function commit() {
   clearTimeout(timer);
   if (draft.value.trim() !== props.search) emit("update:search", draft.value.trim());
}
watch(draft, () => {
   clearTimeout(timer);
   timer = setTimeout(commit, SEARCH_DELAY_MS);
});
// Tashqaridan o'zgarsa (masalan "shu raqamli e'lonlar") — maydonda ham ko'rinsin
watch(
   () => props.search,
   (value) => {
      if (value !== draft.value.trim()) draft.value = value;
   },
);
onBeforeUnmount(() => clearTimeout(timer));
</script>
