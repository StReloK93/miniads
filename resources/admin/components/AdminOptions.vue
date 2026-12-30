<template>
   <fieldset class="adm-options">
      <legend>{{ label }}</legend>
      <button
         v-for="option in options"
         :key="option.value"
         type="button"
         class="adm-option"
         :class="{ 'is-active': option.value === modelValue }"
         :aria-pressed="option.value === modelValue"
         @click="emit('update:modelValue', option.value)"
      >
         {{ option.label }}
         <span v-if="option.count !== undefined">{{ num(option.count) }}</span>
      </button>
   </fieldset>
</template>

<script setup lang="ts">
import { num } from "@admin/modules/format";

/** Filtr oynasidagi bitta savol: variantlardan biri tanlanadi */
defineProps<{ label: string; modelValue: string; options: { value: string; label: string; count?: number }[] }>();
const emit = defineEmits<{ (e: "update:modelValue", value: string): void }>();
</script>
