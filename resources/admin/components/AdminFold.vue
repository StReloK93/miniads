<template>
   <details class="adm-fold">
      <summary>
         <span class="adm-fold-title">{{ title }}</span>
         <span v-if="value" class="adm-fold-value">{{ value }}</span>
         <ChevronDown class="size-4" aria-hidden="true" />
      </summary>
      <div class="adm-fold-body"><slot /></div>
   </details>
</template>

<script setup lang="ts">
import { ChevronDown } from "lucide-vue-next";

/** Yig'ilgan sozlama: yopiq turganda ham hozirgi qiymati o'ngda ko'rinadi */
defineProps<{ title: string; value?: string }>();
</script>
