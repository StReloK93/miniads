<template>
   <!--
      ProductCard bilan bir xil: 112px plitka, sarlavha (2 qator), narx, xususiyatlar, pastda "shahar · vaqt" va yurakcha.
      withFooter — E'lonlarim kartasi: qolgan kunlar, ikonka tugmalar va ikkita tugma.
   -->
   <div class="flex flex-col p-2 bg-(--z-card) border border-(--z-border) rounded-(--z-rounded)" aria-hidden="true">
      <div class="flex gap-3">
         <div class="skeleton size-28 shrink-0 rounded-[calc(var(--z-rounded)-0.375rem)]!" />
         <div class="grow min-w-0 flex flex-col py-0.5">
            <span class="skeleton block h-3.5 w-11/12 rounded-full!" />
            <span class="skeleton block h-3.5 w-3/5 mt-1.5 rounded-full!" />
            <span class="skeleton block h-4.5 w-24 mt-2.5 rounded-full!" />
            <span class="skeleton block h-3 w-2/3 mt-2 rounded-full!" />
            <span class="mt-auto pt-1.5 flex items-center justify-between gap-2">
               <span class="skeleton block h-3 w-1/2 rounded-full!" />
               <span v-if="!withFooter" class="skeleton block size-5 rounded-full!" />
            </span>
         </div>
      </div>
      <div v-if="withFooter" class="mt-3 pt-3 border-t border-(--z-border) flex flex-col gap-2.5">
         <div class="flex items-center justify-between gap-3">
            <span class="flex flex-col gap-1.5">
               <span class="skeleton block h-3 w-24 rounded-full!" />
               <span class="skeleton block h-1 w-40 rounded-full!" />
            </span>
            <span class="skeleton block h-9 w-20 rounded-lg!" />
         </div>
         <div class="flex gap-2">
            <span class="skeleton block h-9 grow rounded-lg!" />
            <span class="skeleton block h-9 grow rounded-lg!" />
         </div>
      </div>
   </div>
</template>

<script setup lang="ts">
withDefaults(defineProps<{ withFooter?: boolean }>(), { withFooter: false });
</script>
