<template>
   <!-- Bo'lim sarlavhasi (16px/700) va o'ngda "Hammasi · N" havolasi -->
   <div class="flex items-center justify-between gap-3 mb-2.5 px-0.5">
      <h2 class="min-w-0 truncate text-[16px] font-bold">{{ title }}</h2>
      <RouterLink
         v-if="to"
         :to="to"
         class="shrink-0 -mr-2 px-2 min-h-10 inline-flex items-center gap-0.5 rounded-full text-[13px] font-semibold text-(--z-muted-text) active:bg-(--z-muted)"
      >
         {{ $t("common.all") }}<template v-if="count"> · {{ count }}</template>
         <ChevronRight class="size-4" />
      </RouterLink>
      <span v-else-if="count" class="shrink-0 text-[13px] font-semibold text-(--z-muted-text) tabular-nums">{{ count }}</span>
   </div>
</template>

<script setup lang="ts">
import { ChevronRight } from "lucide-vue-next";
import type { RouteLocationRaw } from "vue-router";

defineProps<{ title: string; to?: RouteLocationRaw; count?: number | null }>();
</script>
