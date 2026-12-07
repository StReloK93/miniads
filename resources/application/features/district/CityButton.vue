<template>
   <!-- Oq pilyula: qizil belgi, shahar nomi, pastga strelka. Bosilsa — shahar tanlash oynasi -->
   <button
      type="button"
      class="city-button"
      :aria-label="$t('city.change', { city: cityName })"
      aria-haspopup="dialog"
      @click="openSheet"
   >
      <span class="relative flex">
         <!-- Shahar tanlanmagan: belgi sokin "nafas oladi" — bosish mumkinligini ko'rsatadi -->
         <span v-if="showNudge" class="absolute inset-0 rounded-full bg-red-500/40 animate-ping" />
         <MapPin class="relative size-4 text-red-500" stroke-width="2.25" />
      </span>
      <span class="truncate">{{ cityName }}</span>
      <ChevronDown class="size-4 shrink-0 text-(--z-muted-text)" />
   </button>

   <BottomSheet :open="isOpen" :title="$t('district.choose')" @close="isOpen = false">
      <ul class="-mx-1" role="listbox" :aria-label="$t('district.choose')">
         <li v-for="city in options" :key="city.id">
            <button
               type="button"
               role="option"
               :aria-selected="city.id === selectedId"
               class="city-row"
               :disabled="saving"
               @click="choose(city.id)"
            >
               <span class="grow min-w-0 truncate text-[15px]" :class="city.id === selectedId ? 'font-bold' : 'font-medium'">
                  {{ city.name }}
               </span>
               <span v-if="totalsFor(city.id)" class="shrink-0 text-[12px] text-(--z-muted-text) tabular-nums">
                  {{ $t("city.counts", { ads: totalsFor(city.id)!.ads, services: totalsFor(city.id)!.vitrinas }) }}
               </span>
               <span class="size-6 shrink-0 grid place-items-center">
                  <LoaderCircle v-if="saving && pendingId === city.id" class="size-4.5 animate-spin text-(--z-muted-text)" />
                  <Check v-else-if="city.id === selectedId" class="size-5 text-(--z-foreground)" stroke-width="2.5" />
               </span>
            </button>
         </li>
      </ul>
   </BottomSheet>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import { Check, ChevronDown, LoaderCircle, MapPin } from "lucide-vue-next";
import BottomSheet from "@/layouts/BottomSheet.vue";
import { useCityPicker } from "@/features/district/useCityPicker";
import { useOnboardingTour } from "@/features/help/useOnboardingTour";
import { useAuth } from "@shared/store/useAuth";
import { t } from "@shared/i18n";

const emit = defineEmits<{ (e: "changed", districtId: number): void }>();

const authStore = useAuth();
const { cities, selectedId, cityName, totalsFor, prepare, select, saving } = useCityPicker();

const isOpen = ref(false);
const pendingId = ref<number | null>(null);

// "Butun viloyat" birinchi; server ro'yxatidagi 0 ("Barcha shaharlar") shu nom bilan
const options = computed(() => [
   { id: 0, name: t("district.region") },
   ...cities.value.filter((city) => city.id !== 0),
]);

function openSheet() {
   isOpen.value = true;
   prepare();
}

async function choose(id: number) {
   pendingId.value = id;
   try {
      const changed = await select(id);
      if (changed) emit("changed", id);
      isOpen.value = false;
   } catch (error) {
      console.error("Shahar almashmadi.", error);
   } finally {
      pendingId.value = null;
   }
}

const { isOpen: isTourOpen } = useOnboardingTour();
const showNudge = computed(() => Boolean(authStore.user) && !authStore.user?.active_district_id && !isTourOpen.value && !isOpen.value);
</script>

<style scoped>
.city-button {
   display: inline-flex;
   height: 2.5rem;
   max-width: 12rem;
   flex-shrink: 0;
   align-items: center;
   gap: 0.375rem;
   padding: 0 0.75rem 0 0.625rem;
   border-radius: 999px;
   background: var(--z-card);
   box-shadow: 0 1px 2px rgb(15 23 42 / 0.06), 0 4px 12px -4px rgb(15 23 42 / 0.12);
   font-size: 14px;
   font-weight: 600;
   cursor: pointer;
   transition: transform 150ms ease-out;

   &:active {
      transform: scale(0.97);
   }
}

.city-row {
   display: flex;
   width: 100%;
   min-height: 3rem;
   align-items: center;
   gap: 0.75rem;
   padding: 0 0.25rem;
   border-radius: 12px;
   text-align: left;
   cursor: pointer;
   transition: background-color 150ms ease-out;

   &:active {
      background: var(--z-muted);
   }

   &:disabled {
      cursor: wait;
   }
}
</style>
