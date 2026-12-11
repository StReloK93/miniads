<template>
   <NavigationPageDecorator :header-class="['border-b', 'border-(--z-border)']">
      <template #header>
         <div class="flex items-center justify-between gap-3 pt-0.5 pb-3">
            <div class="flex items-center gap-1 min-w-0">
               <PageBackButton />
               <h1 class="text-[20px] font-bold leading-tight truncate">{{ $t("nav.services") }}</h1>
            </div>
            <CityButton />
         </div>
         <!-- Turi bo'yicha, sonlari bilan: "Ustalar · 6" -->
         <nav class="-mx-4 px-4 pb-3 flex gap-2 overflow-x-auto no-scrollbar" :aria-label="$t('services.types')">
            <button type="button" class="chip" :class="{ 'is-active': !type }" :aria-pressed="!type" @click="type = null">
               {{ $t("common.all") }}<template v-if="cityList"> · {{ cityList.length }}</template>
            </button>
            <button
               v-for="key in VITRINA_TYPE_KEYS"
               :key="key"
               type="button"
               class="chip"
               :class="{ 'is-active': type === key }"
               :aria-pressed="type === key"
               @click="type = key"
            >
               {{ $t(`services.kindsPlural.${key}`) }}
               <span v-if="typeCounts[key]" class="opacity-60 tabular-nums">· {{ typeCounts[key] }}</span>
            </button>
         </nav>
      </template>

      <template #content>
         <div class="flex flex-col gap-3 pb-2">
            <div v-if="!cityList" class="card divide-y divide-(--z-border)">
               <VitrinaRowSkeleton v-for="n in 5" :key="n" />
            </div>

            <div v-else-if="visible.length" class="card divide-y divide-(--z-border)" :class="{ 'opacity-60': isLoading }">
               <VitrinaRow v-for="vitrina in visible" :key="vitrina.id" :vitrina="vitrina" />
            </div>

            <div v-else class="card py-10 px-6 flex flex-col items-center text-center">
               <Store class="size-8 text-(--z-muted-text) mb-2.5" />
               <p class="text-[15px] font-semibold">{{ $t("services.empty") }}</p>
            </div>

            <!-- Boshqa shaharlarda ham bor: bir bosishda butun viloyat -->
            <button v-if="othersCount > 0" type="button" class="others" @click="showWholeRegion">
               <span class="grow text-left">{{ $t("services.others", { n: othersCount }, othersCount) }}</span>
               <span class="font-semibold text-(--z-foreground)">{{ $t("services.show") }}</span>
            </button>

            <!-- Biznes egalari uchun taklif (vitrina so'zi faqat egasiga) -->
            <div class="cta">
               <span class="min-w-0 grow">
                  <span class="block text-[15px] font-semibold">{{ $t("services.ctaTitle") }}</span>
                  <span class="block mt-0.5 text-[13px] text-(--z-muted-text) leading-snug">{{ $t("services.ctaText") }}</span>
               </span>
               <RouterLink :to="{ name: summary?.vitrinas.length ? 'my-vitrinas' : 'my-vitrina' }" class="cta-button">
                  {{ summary?.vitrinas.length ? $t(summary.vitrinas.length > 1 ? "vitrina.mineList" : "vitrina.mine") : $t("profile.tiles.vitrinaCreate") }}
               </RouterLink>
            </div>
         </div>
      </template>
   </NavigationPageDecorator>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { Store } from "lucide-vue-next";
import PageBackButton from "@/layouts/PageBackButton.vue";
import NavigationPageDecorator from "@/layouts/NavigationPageDecorator.vue";
import CityButton from "@/features/district/CityButton.vue";
import VitrinaRow from "@/features/vitrina/VitrinaRow.vue";
import VitrinaRowSkeleton from "@/features/vitrina/VitrinaRowSkeleton.vue";
import { useCityPicker } from "@/features/district/useCityPicker";
import { useProfileSummary } from "@/features/profile/useProfileSummary";
import { VITRINA_TYPE_KEYS } from "@/features/vitrina/vitrinaKit";
import VitrinaRepo from "@shared/entities/Vitrina/VitrinaRepo";
import { useAuth } from "@shared/store/useAuth";
import type { IVitrina, VitrinaType } from "@shared/types";

const route = useRoute();
const router = useRouter();
const authStore = useAuth();
const { select } = useCityPicker();
const { summary } = useProfileSummary();

// ?type=menu — bosh sahifadagi tezkor yo'nalishlar shu yerga olib keladi
const initialType = String(route.query.type ?? "");
const type = ref<VitrinaType | null>((VITRINA_TYPE_KEYS as string[]).includes(initialType) ? (initialType as VitrinaType) : null);
watch(type, (value) => router.replace({ query: { ...route.query, type: value ?? undefined } }));

/** cityList — tanlangan shahar (+ butun viloyat), allList — hamma shaharlar; turi bo'yicha saralash shu yerda */
const cityList = ref<IVitrina[] | null>(null);
const allList = ref<IVitrina[] | null>(null);
const isLoading = ref(false);

const cityId = computed(() => authStore.user?.active_district_id || null);

const visible = computed(() => (cityList.value ?? []).filter((vitrina) => !type.value || vitrina.type === type.value));

const typeCounts = computed(() => {
   const result: Partial<Record<VitrinaType, number>> = {};
   for (const vitrina of cityList.value ?? []) result[vitrina.type] = (result[vitrina.type] ?? 0) + 1;
   return result;
});

const othersCount = computed(() => {
   if (!cityId.value || !allList.value || !cityList.value) return 0;
   const ofType = (list: IVitrina[]) => list.filter((vitrina) => !type.value || vitrina.type === type.value).length;
   return Math.max(0, ofType(allList.value) - ofType(cityList.value));
});

let lastRequest = 0;
async function load() {
   const requestId = ++lastRequest;
   isLoading.value = true;
   try {
      const [city, all] = await Promise.all([
         VitrinaRepo.index({ city_id: cityId.value }),
         // Shahar tanlanmagan bo'lsa ikkalasi bir xil — ikkinchi so'rov shart emas
         cityId.value ? VitrinaRepo.index() : null,
      ]);
      if (requestId !== lastRequest) return;
      cityList.value = city.data;
      allList.value = all?.data ?? city.data;
   } catch (error) {
      console.error("Xizmatlar yuklanmadi.", error);
      cityList.value ??= [];
   } finally {
      if (requestId === lastRequest) isLoading.value = false;
   }
}

async function showWholeRegion() {
   try {
      await select(0);
   } catch (error) {
      console.error("Shahar almashmadi.", error);
   }
}

watch(cityId, load);
onMounted(load);
</script>

<style scoped>
.chip {
   display: inline-flex;
   height: 2.5rem;
   flex-shrink: 0;
   align-items: center;
   gap: 0.25rem;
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
}

.card {
   overflow: hidden;
   border: 1px solid var(--z-border);
   border-radius: 16px;
   background: var(--z-card);
}

.others {
   display: flex;
   min-height: 3rem;
   align-items: center;
   gap: 0.75rem;
   padding: 0 1rem;
   border-radius: 14px;
   background: var(--z-secondary);
   color: var(--z-muted-text);
   font-size: 13px;
   cursor: pointer;
   transition: transform 150ms ease-out;

   &:active {
      transform: scale(0.98);
   }
}

.cta {
   display: flex;
   align-items: center;
   gap: 0.75rem;
   padding: 1rem;
   border: 1.5px dashed var(--z-border);
   border-radius: 16px;
}

.cta-button {
   display: inline-flex;
   height: 2.5rem;
   flex-shrink: 0;
   align-items: center;
   padding: 0 1rem;
   border-radius: 999px;
   background: var(--z-primary);
   color: var(--z-primary-foreground);
   font-size: 13px;
   font-weight: 600;
   white-space: nowrap;
   transition: transform 150ms ease-out;

   &:active {
      transform: scale(0.97);
   }
}
</style>
