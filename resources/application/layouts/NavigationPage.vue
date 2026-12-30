<template>
   <main class="h-full">
      <router-view v-slot="{ Component, route }">
         <transition name="page-fade" mode="out-in">
            <!-- Manzil bo'yicha: e'londan boshqa bo'limga o'tilganda ("Hammasi") o'sha bo'lim yuklanadi -->
            <component :is="Component" :key="route.path" />
         </transition>
      </router-view>
      <BottomNavigator
         class="absolute bottom-[calc(var(--safe-area-bottom)+var(--spacing)*2)] left-2 right-2 z-100"
      />
   </main>
</template>

<script setup lang="ts">
import BottomNavigator from "@/layouts/BottomNavigator.vue";
</script>
