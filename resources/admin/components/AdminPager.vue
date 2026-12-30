<template>
   <footer v-if="meta && meta.last_page > 1" ref="root" class="adm-pager">
      <BaseButton size="sm" severity="secondary" :disabled="meta.current_page <= 1 || loading" @click="go(meta.current_page - 1)">
         Oldingi
      </BaseButton>
      <span>{{ meta.current_page }} / {{ meta.last_page }}</span>
      <BaseButton
         size="sm"
         severity="secondary"
         :disabled="meta.current_page >= meta.last_page || loading"
         @click="go(meta.current_page + 1)"
      >
         Keyingi
      </BaseButton>
   </footer>
</template>

<script setup lang="ts">
import { ref } from "vue";
import BaseButton from "@shared/ui/BaseButton.vue";

export type PageMeta = { current_page: number; last_page: number; total: number };

defineProps<{ meta: PageMeta | null; loading?: boolean }>();
const emit = defineEmits<{ (e: "go", page: number): void }>();
const root = ref<HTMLElement | null>(null);

/** Keyingi sahifa o'z boshidan ko'rinsin: tugma ro'yxat oxirida turadi */
function go(page: number) {
   emit("go", page);
   root.value?.closest(".adm-section")?.scrollIntoView({ block: "start" });
}
</script>
