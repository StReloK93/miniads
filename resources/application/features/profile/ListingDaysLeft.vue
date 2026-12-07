<template>
   <div class="min-w-0 grow">
      <p class="inline-flex items-center gap-1 text-xs font-medium" :class="tone.text">
         <component :is="permanent ? InfinityIcon : expired ? CircleOff : Timer" class="size-3.5" />
         {{ label }}
      </p>
      <div v-if="!expired && !permanent" class="mt-1.5 h-1 w-full max-w-40 rounded-full bg-(--z-muted) overflow-hidden">
         <div
            class="h-full rounded-full transition-[width] duration-500"
            :class="tone.bar"
            :style="{ width: `${percent}%` }"
         />
      </div>
   </div>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { CircleOff, Infinity as InfinityIcon, Timer } from "lucide-vue-next";
import { useI18n } from "vue-i18n";

/**
 * E'lon muddati: "4 kun qoldi" va ingichka chiziq. 2 kun va undan kam qolsa — ogohlantiruvchi rang.
 * `current` — qolgan kunlar (kasr bo'lishi mumkin, muddati o'tgan bo'lsa manfiy), `max` — to'liq muddat.
 */
const props = defineProps<{
   current: number | null;
   max: number | null;
   /** Muddatsiz e'lon (kategoriya yoki admin shunday qo'ygan): kun sanalmaydi */
   permanent?: boolean;
}>();

const { t } = useI18n();
const WARNING_DAYS = 2;

const expired = computed(() => !props.permanent && (props.current ?? 0) <= 0);
const daysLeft = computed(() => Math.floor(props.current ?? 0));

const label = computed(() => {
   if (props.permanent) return t("listing.permanent");
   if (expired.value) return t("listing.expired");
   if (daysLeft.value < 1) return t("listing.endsToday");
   if (daysLeft.value === 1) return t("listing.endsTomorrow");
   return t("listing.daysLeft", daysLeft.value);
});

const percent = computed(() => {
   if (!props.max) return 0;
   return Math.max(4, Math.min(100, ((props.current ?? 0) / props.max) * 100));
});

const tone = computed(() => {
   if (expired.value) return { text: "text-(--z-muted-text)", bar: "" };
   // Tugashiga oz qoldi — to'q sariq (#EA580C), qizil emas
   if ((props.current ?? 0) <= WARNING_DAYS) return { text: "text-[#EA580C] dark:text-orange-400 font-semibold", bar: "bg-[#EA580C]" };
   return { text: "text-(--z-muted-text)", bar: "bg-(--z-primary)" };
});
</script>
