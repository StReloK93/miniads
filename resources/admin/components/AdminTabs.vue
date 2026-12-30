<template>
   <div class="adm-tabs" role="tablist">
      <button
         v-for="tab in tabs"
         :key="tab.value"
         type="button"
         role="tab"
         class="adm-tab"
         :class="{ 'is-active': tab.value === modelValue }"
         :aria-selected="tab.value === modelValue"
         @click="tab.value !== modelValue && emit('update:modelValue', tab.value)"
      >
         {{ tab.label }}<span v-if="tab.count">{{ num(tab.count) }}</span>
      </button>
   </div>
</template>

<script setup lang="ts">
import { num } from "@admin/modules/format";

/** Sahifa ichidagi tanlov: holat, davr, ko'rinish. Tanlovni URL'da saqlash — useUrlFilters */
defineProps<{ modelValue: string; tabs: { value: string; label: string; count?: number }[] }>();
const emit = defineEmits<{ (e: "update:modelValue", value: string): void }>();
</script>
