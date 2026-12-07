<template>
   <!-- Joylash qadamlari: 2 ta bo'lak va yozuv "1/2 · Bo'lim tanlang" -->
   <div class="flex flex-col gap-1.5" role="progressbar" :aria-valuenow="step" aria-valuemin="1" aria-valuemax="2">
      <div class="grid grid-cols-2 gap-1.5">
         <span class="h-1 rounded-full bg-(--z-primary)" />
         <span class="h-1 rounded-full transition-colors duration-200 ease-out" :class="step >= 2 ? 'bg-(--z-primary)' : 'bg-(--z-border)'" />
      </div>
      <p class="text-[12px] font-medium text-(--z-muted-text)">
         {{ step }}/2 · {{ step === 1 ? $t("create.chooseCategory") : $t("create.details") }}
      </p>
   </div>
</template>

<script setup lang="ts">
defineProps<{ step: 1 | 2 }>();
</script>
