<template>
   <AdminPage>
      <ul class="adm-list">
         <li v-for="link in SETTINGS" :key="link.name">
            <RouterLink class="adm-row" :to="{ name: link.name }">
               <span class="adm-row-main">
                  <span class="adm-row-title">{{ link.label }}</span>
                  <span class="adm-row-meta">{{ link.hint }}</span>
               </span>
               <ChevronRight class="size-4" aria-hidden="true" />
            </RouterLink>
         </li>
      </ul>

      <section class="adm-section">
         <header class="adm-section-head"><h2>Ko'rinish</h2></header>
         <ThemeSwitcher variant="segmented" class="justify-self-start" />
      </section>

      <!-- Kompyuterda bu havola yon menyuda turadi -->
      <a class="adm-link min-[960px]:hidden" href="/">Ilovaga qaytish</a>
   </AdminPage>
</template>

<script setup lang="ts">
import { RouterLink } from "vue-router";
import { ChevronRight } from "lucide-vue-next";
import AdminPage from "@admin/components/AdminPage.vue";
import ThemeSwitcher from "@shared/ui/ThemeSwitcher.vue";
import { SETTINGS } from "@admin/modules/navigation";
</script>
