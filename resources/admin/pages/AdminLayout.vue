<template>
   <div class="adm-layout">
      <!-- Kompyuter: yon panel. Telefon: pastki panel. Ikkalasida bir xil oltita bo'lim -->
      <aside class="adm-side" aria-label="Bo'limlar">
         <RouterLink class="adm-side-brand" :to="{ name: 'admin-home' }">Miniads</RouterLink>
         <RouterLink
            v-for="section in SECTIONS"
            :key="section.label"
            :to="{ name: section.links[0].name }"
            :class="{ 'is-active': section === current }"
            :aria-current="section === current ? 'page' : undefined"
         >
            <component :is="section.icon" class="size-4.5" aria-hidden="true" />{{ section.label }}
         </RouterLink>
         <div class="adm-side-foot">
            <a href="/"><ArrowLeft class="size-4.5" aria-hidden="true" />Ilovaga qaytish</a>
         </div>
      </aside>

      <main class="adm-content">
         <RouterView v-slot="{ Component, route: viewRoute }">
            <Transition name="adm-fade" mode="out-in">
               <component :is="Component" :key="String(viewRoute.name)" />
            </Transition>
         </RouterView>
      </main>

      <nav class="adm-dock" aria-label="Bo'limlar">
         <RouterLink
            v-for="section in SECTIONS"
            :key="section.label"
            :to="{ name: section.links[0].name }"
            :class="{ 'is-active': section === current }"
            :aria-current="section === current ? 'page' : undefined"
         >
            <component :is="section.icon" class="size-5.5" stroke-width="1.75" aria-hidden="true" />{{ section.label }}
         </RouterLink>
      </nav>
   </div>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { RouterLink, RouterView, useRoute } from "vue-router";
import { ArrowLeft } from "lucide-vue-next";
import { SECTIONS, sectionOf } from "@admin/modules/navigation";

const route = useRoute();
const current = computed(() => sectionOf(route.name));
</script>
