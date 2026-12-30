<template>
   <p v-if="!rows.length" class="adm-empty">{{ empty }}</p>
   <template v-else>
      <ul class="adm-ranks">
         <li v-for="(row, index) in visibleRows" :key="`${row.label}-${index}`" class="adm-rank">
            <span class="adm-rank-name">{{ row.label }}</span>
            <span class="adm-rank-value">{{ row.detail }}</span>
            <span class="adm-track"><i :style="{ width: `${(row.value / max) * 100}%` }" /></span>
         </li>
      </ul>
      <button v-if="rows.length > limit" type="button" class="adm-link" @click="expanded = !expanded">
         {{ expanded ? "Yig'ish" : `Yana ${rows.length - limit} ta` }}
      </button>
   </template>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";

/** Reyting: nom, o'ngda son, ostida nisbiy chiziq. Uzun ro'yxat avval qisqa ko'rsatiladi. */
const props = withDefaults(
   defineProps<{ rows: { label: string; value: number; detail: string }[]; empty: string; limit?: number }>(),
   { limit: 6 },
);

const expanded = ref(false);
const max = computed(() => Math.max(...props.rows.map((row) => row.value), 1));
const visibleRows = computed(() => (expanded.value ? props.rows : props.rows.slice(0, props.limit)));
</script>
