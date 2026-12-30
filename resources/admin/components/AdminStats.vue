<template>
   <div class="adm-stats" :class="{ 'is-loading': loading }" :data-count="items.length">
      <component
         :is="selectable ? 'button' : 'div'"
         v-for="item in items"
         :key="item.key"
         :type="selectable ? 'button' : undefined"
         class="adm-stat"
         :class="{ 'is-active': selectable && item.key === modelValue }"
         :aria-pressed="selectable ? item.key === modelValue : undefined"
         @click="selectable && emit('update:modelValue', item.key)"
      >
         <span class="adm-stat-label">{{ item.label }}</span>
         <span class="adm-stat-value">{{ typeof item.value === "number" ? num(item.value) : item.value }}</span>
         <span v-if="item.note" class="adm-stat-note">{{ item.note }}</span>
      </component>
   </div>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { num } from "@admin/modules/format";

/** Asosiy raqamlar qatori. v-model berilsa — har biri tugma: bosilsa pastdagi grafik yoki ro'yxat o'zgaradi. */
const props = defineProps<{
   items: { key: string; label: string; value: number | string; note?: string }[];
   modelValue?: string;
   loading?: boolean;
}>();
const emit = defineEmits<{ (e: "update:modelValue", value: string): void }>();
const selectable = computed(() => props.modelValue !== undefined);
</script>
