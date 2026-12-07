<template>
   <!-- Shaharlar qatori: tanlangani qora, MapPin bilan. Ochilganda tanlangan chip ko'rinadigan joyga suriladi -->
   <nav ref="row" class="-mx-4 px-4 pb-3 flex gap-2 overflow-x-auto no-scrollbar" :aria-label="$t('district.choose')">
      <button
         v-for="city in options"
         :key="city.id"
         type="button"
         class="chip"
         :class="{ 'is-active': city.id === selectedId }"
         :data-selected="city.id === selectedId || undefined"
         :aria-pressed="city.id === selectedId"
         :disabled="saving"
         @click="choose(city.id)"
      >
         <MapPin v-if="city.id === selectedId" class="size-4 shrink-0" stroke-width="2.25" />
         {{ city.name }}
      </button>
   </nav>
</template>

<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from "vue";
import { MapPin } from "lucide-vue-next";
import { useCityPicker } from "@/features/district/useCityPicker";
import { t } from "@shared/i18n";

const { cities, selectedId, prepare, select, saving } = useCityPicker();
const row = ref<HTMLElement | null>(null);

const options = computed(() => [{ id: 0, name: t("district.region") }, ...cities.value.filter((city) => city.id !== 0)]);

async function choose(id: number) {
   try {
      await select(id);
   } catch (error) {
      console.error("Shahar almashmadi.", error);
   }
}

function revealSelected(smooth = false) {
   nextTick(() => {
      const el = row.value?.querySelector<HTMLElement>("[data-selected]");
      el?.scrollIntoView({ inline: "center", block: "nearest", behavior: smooth ? "smooth" : "auto" });
   });
}

watch(selectedId, () => revealSelected(true));
watch(() => options.value.length, () => revealSelected());

onMounted(async () => {
   await prepare();
   revealSelected();
});
</script>

<style scoped>
.chip {
   display: inline-flex;
   height: 2.5rem;
   flex-shrink: 0;
   align-items: center;
   gap: 0.375rem;
   padding: 0 0.875rem;
   border: 1px solid var(--z-border);
   border-radius: 999px;
   background: var(--z-card);
   font-size: 13px;
   font-weight: 600;
   white-space: nowrap;
   cursor: pointer;
   transition:
      background-color 150ms ease-out,
      color 150ms ease-out,
      transform 150ms ease-out;

   &:active {
      transform: scale(0.97);
   }

   &.is-active {
      border-color: var(--z-primary);
      background: var(--z-primary);
      color: var(--z-primary-foreground);
   }

   &:disabled {
      cursor: wait;
   }
}
</style>
