<template>
   <!--
      E'lon formasi yuklanguncha: BaseForm bilan bir xil karkas va o'lchamlar —
      rasmlar (4 ustunli kvadratlar), sarlavha, narx, tavsif (4 qator), shahar, aloqa; pastda izoh va tugma.
   -->
   <div class="grid grid-rows-[1fr_auto] -mx-4" aria-hidden="true">
      <main class="relative">
         <div class="absolute inset-0 overflow-hidden px-4 py-3">
            <div class="mb-3">
               <span class="skeleton label" />
               <div class="grid grid-cols-4 sm:grid-cols-5 gap-2 py-1">
                  <span class="skeleton block aspect-square rounded-xl!" />
               </div>
            </div>
            <div v-for="field in fields" :key="field.key" class="mb-3">
               <span class="skeleton label" :style="{ width: field.label }" />
               <span class="skeleton block w-full rounded-(--z-rounded)!" :class="field.height" />
            </div>
         </div>
      </main>
      <footer class="flex flex-col items-center gap-3 px-4 py-4 pb-0 border-t border-(--z-border)">
         <span class="skeleton block h-3.5 w-3/4 rounded-full!" />
         <span class="skeleton h-11 w-full rounded-(--z-rounded)!" />
      </footer>
   </div>
</template>

<script setup lang="ts">
// Maydonlar ProductInputs tartibida; balandliklar: oddiy maydon 45px, tavsif (4 qator) ~104px
const fields = [
   { key: "title", label: "4.5rem", height: "h-[45px]" },
   { key: "price", label: "3rem", height: "h-[45px]" },
   { key: "description", label: "4rem", height: "h-26" },
   { key: "district", label: "3.5rem", height: "h-[45px]" },
   { key: "phone", label: "5rem", height: "h-[45px]" },
];
</script>

<style scoped>
/* Maydon sarlavhasi: text-xs (16px qator) + mb-1.5 */
.label {
   display: block;
   width: 4rem;
   height: 0.75rem;
   margin: 0.125rem 0.125rem 0.5rem;
   border-radius: 999px;
}
</style>
