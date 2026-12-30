<template>
   <section class="adm-page">
      <header class="adm-head">
         <RouterLink v-if="settings" class="adm-back" :to="{ name: 'admin-settings' }">
            <ChevronLeft class="size-4" aria-hidden="true" />Sozlama
         </RouterLink>
         <div class="adm-head-row">
            <div class="min-w-0">
               <h1>{{ title ?? settings?.label ?? section.label }}</h1>
               <p v-if="subtitle">{{ subtitle }}</p>
            </div>
            <div v-if="$slots.actions" class="adm-head-actions"><slot name="actions" /></div>
         </div>
         <!-- Bo'lim ichidagi sahifalar -->
         <nav v-if="!settings && section.links.length > 1" class="adm-sections" :aria-label="section.label">
            <RouterLink v-for="link in section.links" :key="link.name" :to="{ name: link.name }">{{ link.label }}</RouterLink>
         </nav>
      </header>

      <p v-if="error" class="adm-alert" role="alert">
         {{ error }}
         <button v-if="retry" type="button" class="adm-link" @click="retry">Qayta urinish</button>
      </p>

      <slot />

      <!-- Amal natijasi: sahifaning qayerida bo'lsa ham ko'rinadi, o'zi yo'qoladi -->
      <Teleport to="body">
         <Transition name="adm-toast">
            <p v-if="toast" class="adm-toast" role="status">{{ toast }}</p>
         </Transition>
      </Teleport>
   </section>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { RouterLink, useRoute } from "vue-router";
import { ChevronLeft } from "lucide-vue-next";
import { sectionOf, settingsPage } from "@admin/modules/navigation";

/** Har bir admin sahifasining qolipi: nomi, bo'lim tablari, xato va xabar. Nomi menyudan olinadi. */
const props = defineProps<{
   title?: string;
   subtitle?: string;
   error?: string | null;
   retry?: () => void;
   notice?: string | null;
}>();

const route = useRoute();
// Boshqa sahifaga o'tilayotganda sarlavha o'zgarib ketmasin — ochilgan paytdagi route
const settings = settingsPage(route.name);
const section = computed(() => sectionOf(route.name));

const TOAST_MS = 4000;
const toast = ref("");
let timer: ReturnType<typeof setTimeout> | undefined;
watch(
   () => props.notice,
   (notice) => {
      clearTimeout(timer);
      toast.value = notice ?? "";
      if (notice) timer = setTimeout(() => (toast.value = ""), TOAST_MS);
   },
);
onBeforeUnmount(() => clearTimeout(timer));
</script>
