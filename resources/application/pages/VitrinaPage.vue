<template>
   <section class="full-page flex flex-col">
      <aside v-if="vitrina" class="grow relative -mt-[calc(var(--safe-area-top)+var(--spacing)*4)]">
         <article class="absolute inset-0 overflow-y-auto no-scrollbar pb-6">
            <!-- Muqova 96px: rasm yoki avatar rangi -->
            <header class="cover" :style="{ '--tone': meta.tone }">
               <img v-if="cover" :src="cover" :alt="vitrina.name" class="absolute inset-0 size-full object-cover" />
               <div class="cover-actions">
                  <button v-if="showAppBackButton" type="button" class="cover-button" :aria-label="$t('common.back')" @click="goBack(router)">
                     <ArrowLeft class="size-5" />
                  </button>
                  <button type="button" class="cover-button ml-auto" :aria-label="$t('product.share')" @click="share">
                     <component :is="isCopied ? Check : Share2" class="size-4.5" />
                  </button>
               </div>
            </header>

            <main class="px-4">
               <!-- Avatar 64px muqovaga chiqib turadi -->
               <VitrinaAvatar :vitrina="vitrina" class="relative -mt-8 size-16 text-xl border-4 border-(--z-background)" />

               <h1 class="mt-2 text-[20px] font-bold leading-tight flex items-center gap-1.5">
                  <span>{{ vitrina.name }}</span>
                  <VitrinaVerified v-if="vitrina.is_verified" class="size-5" />
               </h1>
               <p class="mt-1 text-[13px] text-(--z-muted-text) truncate">
                  {{ $t(`services.kinds.${vitrina.type}`) }} · {{ vitrina.address || vitrina.district?.name || $t("district.region") }}
               </p>

               <!-- Ikki plashka: holat/ish vaqti va qo'shimcha ma'lumot -->
               <div class="mt-4 grid grid-cols-2 gap-2">
                  <div class="plaque">
                     <Clock class="size-4 shrink-0 text-(--z-muted-text)" />
                     <span class="min-w-0">
                        <span
                           class="block text-[13px] font-semibold truncate"
                           :class="{ 'text-[#15803D]': openNow === 'open' }"
                        >
                           {{ openNow === "open" ? $t("services.open") : openNow === "closed" ? $t("services.closed") : $t("vitrina.form.hours") }}
                        </span>
                        <span class="block text-[12px] text-(--z-muted-text) truncate">{{ vitrina.work_hours || "—" }}</span>
                     </span>
                  </div>
                  <component :is="extraInfo.action ? 'button' : 'div'" type="button" class="plaque text-left" @click="extraInfo.action?.()">
                     <component :is="extraInfo.icon" class="size-4 shrink-0 text-(--z-muted-text)" />
                     <span class="min-w-0">
                        <span class="block text-[13px] font-semibold truncate">{{ extraInfo.title }}</span>
                        <span class="block text-[12px] text-(--z-muted-text) truncate">{{ extraInfo.text }}</span>
                     </span>
                  </component>
               </div>

               <!-- Egasi uchun: holati va tahrirlash -->
               <div v-if="vitrina.is_owner" class="owner-bar mt-4" :class="`is-${vitrina.status}`">
                  <p class="grow text-xs leading-snug">
                     {{ $t(`vitrina.status.${vitrina.status}`) }}
                     <template v-if="vitrina.reject_reason">— {{ vitrina.reject_reason }}</template>
                  </p>
                  <BaseButton size="xs" severity="secondary" @click="router.push({ name: 'my-vitrina', params: { id: vitrina.id } })">
                     <template #icon><Pencil class="size-3.5" /></template>
                     {{ $t("vitrina.edit") }}
                  </BaseButton>
               </div>

               <p v-if="vitrina.description" class="mt-4 text-[14px] leading-relaxed whitespace-pre-line select-text">
                  {{ vitrina.description }}
               </p>

               <!-- Bo'limlar: tepada yopishib turadigan chiplar -->
               <nav v-if="groups.length > 1" class="section-chips">
                  <button type="button" class="section-chip" :class="{ 'is-active': activeGroup === 'all' }" @click="activeGroup = 'all'">
                     {{ $t("common.all") }}
                  </button>
                  <button
                     v-for="group in groups"
                     :key="group.key"
                     type="button"
                     class="section-chip"
                     :class="{ 'is-active': activeGroup === group.key }"
                     @click="activeGroup = group.key"
                  >
                     {{ group.name }}
                     <span class="opacity-60 tabular-nums">{{ group.items.length }}</span>
                  </button>
               </nav>

               <section v-for="group in visibleGroups" :key="group.key" class="mt-5">
                  <h2 v-if="groups.length > 1 && activeGroup === 'all'" class="text-[16px] font-bold mb-2.5">{{ group.name }}</h2>
                  <!-- Pozitsiyalar qatorlarda: nom / izoh / narx o'ngda -->
                  <div class="card px-3 divide-y divide-(--z-border)">
                     <VitrinaItemCard
                        v-for="item in group.items"
                        :key="item.id"
                        :item="item"
                        layout="list"
                        :tone="meta.tone"
                        :icon="meta.icon"
                        @open="openedItem = $event"
                     />
                  </div>
               </section>

               <p v-if="!groups.length" class="py-12 text-center text-sm text-(--z-muted-text)">{{ $t("vitrina.emptyItems") }}</p>
            </main>
         </article>
      </aside>

      <aside v-else-if="isFirstLoading" class="grow overflow-hidden" aria-hidden="true">
         <!-- Haqiqiy sahifa tartibida: 96px muqova, 64px avatar, nom, tur, ikki plashka, qatorlar kartasi -->
         <div class="skeleton h-[calc(6rem+var(--safe-area-top))] rounded-none! -mt-[calc(var(--safe-area-top)+var(--spacing)*4)]"></div>
         <div class="px-4">
            <div class="relative -mt-8 size-16 rounded-full border-4 border-(--z-background) bg-(--z-background)">
               <span class="skeleton block size-full rounded-full!"></span>
            </div>
            <span class="skeleton block h-5 w-48 mt-2 rounded-full!"></span>
            <span class="skeleton block h-3.5 w-40 mt-2 rounded-full!"></span>
            <div class="mt-4 grid grid-cols-2 gap-2">
               <div v-for="n in 2" :key="n" class="plaque">
                  <span class="skeleton block size-4 shrink-0 rounded-full!"></span>
                  <span class="grow flex flex-col gap-1.5">
                     <span class="skeleton block h-3 w-3/4 rounded-full!"></span>
                     <span class="skeleton block h-2.5 w-1/2 rounded-full!"></span>
                  </span>
               </div>
            </div>
            <div class="card px-3 mt-5 divide-y divide-(--z-border)">
               <div v-for="n in 4" :key="n" class="flex items-center gap-3 py-3">
                  <span class="skeleton block size-14 shrink-0 rounded-xl!"></span>
                  <span class="grow flex flex-col gap-1.5">
                     <span class="skeleton block h-3.5 w-3/5 rounded-full!"></span>
                     <span class="skeleton block h-3 w-2/5 rounded-full!"></span>
                  </span>
                  <span class="skeleton block h-3.5 w-14 rounded-full!"></span>
               </div>
            </div>
         </div>
      </aside>

      <aside v-else class="grow flex flex-col items-center justify-center text-center p-6">
         <Store class="size-10 text-(--z-muted-text) mb-3" />
         <h2 class="text-lg font-bold mb-1">{{ $t("vitrina.notFound") }}</h2>
         <BaseButton class="mt-4" severity="secondary" @click="router.replace({ name: 'vitrinas' })">{{ $t("vitrina.all") }}</BaseButton>
      </aside>

      <!-- Bog'lanish: doim pastda — "Telegram" (kulrang) + "Qo'ng'iroq qilish" (qora, kengroq) -->
      <aside v-if="vitrina && (vitrina.phone || vitrina.telegram)" class="px-4 pt-3 border-t border-(--z-border) bg-(--z-card) flex gap-2.5">
         <BaseButton
            v-if="vitrina.telegram"
            :severity="vitrina.phone ? 'secondary' : 'primary'"
            :class="vitrina.phone ? 'basis-2/5' : 'grow'"
            @click="contactTelegram"
         >
            <template #icon><Send class="size-4.5 mr-1.5" /></template>
            Telegram
         </BaseButton>
         <BaseButton v-if="vitrina.phone" class="grow" @click="contactPhone">
            <template #icon><Phone class="size-4.5 mr-1.5" /></template>
            {{ $t("product.call") }}
         </BaseButton>
      </aside>

      <VitrinaItemDrawer
         :item="openedItem"
         :telegram="vitrina?.telegram"
         :phone="vitrina?.phone"
         @close="openedItem = null"
      />
   </section>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, type Component } from "vue";
import { useRoute, useRouter } from "vue-router";
import { isTMA, postEvent } from "@tma.js/bridge";
import {
   ArrowLeft,
   AtSign,
   Check,
   ChevronRight,
   Clock,
   MapPin,
   Navigation,
   Send,
   Pencil,
   Phone,
   Share2,
   Store,
} from "lucide-vue-next";
import { t } from "@shared/i18n";
import BaseButton from "@shared/ui/BaseButton.vue";
import VitrinaRepo from "@shared/entities/Vitrina/VitrinaRepo";
import { useFetchDecorator } from "@shared/composables/useFetch";
import type { IVitrina, IVitrinaItem } from "@shared/types";
import { goBack, showAppBackButton } from "@/modules/navigation";
import { track } from "@/modules/activity";
import VitrinaAvatar from "@/features/vitrina/VitrinaAvatar.vue";
import VitrinaItemCard from "@/features/vitrina/VitrinaItemCard.vue";
import VitrinaItemDrawer from "@/features/vitrina/VitrinaItemDrawer.vue";
import VitrinaVerified from "@/features/vitrina/VitrinaVerified.vue";
import { VITRINA_TYPES, callPhone, openState, openTelegram, openUrl, storageUrl } from "@/features/vitrina/vitrinaKit";

const route = useRoute();
const router = useRouter();
const { data: vitrina, execute, isFirstLoading } = useFetchDecorator<IVitrina>(VitrinaRepo.show);

const meta = computed(() => VITRINA_TYPES[vitrina.value?.type ?? "shop"] ?? VITRINA_TYPES.shop);
const cover = computed(() => storageUrl(vitrina.value?.cover));
const openedItem = ref<IVitrinaItem | null>(null);

/* ----- Bo'limlar bo'yicha guruhlash; bo'limsiz mahsulotlar — "Boshqa" ----- */
const activeGroup = ref<string>("all");

const groups = computed(() => {
   const items = vitrina.value?.items ?? [];
   const result = (vitrina.value?.sections ?? [])
      .map((section) => ({
         key: String(section.id),
         name: section.name,
         items: items.filter((item) => item.vitrina_section_id === section.id),
      }))
      .filter((group) => group.items.length);

   const sectionIds = new Set((vitrina.value?.sections ?? []).map((section) => section.id));
   const rest = items.filter((item) => !item.vitrina_section_id || !sectionIds.has(item.vitrina_section_id));
   if (rest.length) result.push({ key: "other", name: t("vitrina.otherSection"), items: rest });

   // Ko'rinish: egasi tanlagani yoki vitrina turidan (do'kon, portfolio, uylar — plitka; menyu, narxnoma — ro'yxat)
   const layout = vitrina.value?.layout ?? meta.value.layout;
   return result.map((group) => ({ ...group, layout }));
});

const visibleGroups = computed(() =>
   activeGroup.value === "all" ? groups.value : groups.value.filter((group) => group.key === activeGroup.value),
);

/* ----- Plashkalar: hozir ochiqmi va qo'shimcha ma'lumot (manzil → Instagram → mahsulotlar soni) ----- */
const openNow = computed(() => openState(vitrina.value?.work_hours));

type ExtraInfo = { icon: Component; title: string; text: string; action?: () => void };

const extraInfo = computed<ExtraInfo>(() => {
   const v = vitrina.value;
   if (v?.address) {
      return {
         icon: Navigation,
         title: t("vitrina.form.address"),
         text: v.address,
         action: () => openUrl(`https://maps.google.com/?q=${encodeURIComponent(v.address!)}`),
      };
   }
   if (v?.instagram) {
      return { icon: AtSign, title: "Instagram", text: `@${v.instagram}`, action: () => openUrl(`https://instagram.com/${v.instagram}`) };
   }
   return {
      icon: MapPin,
      title: v?.district?.name || t("district.region"),
      text: v?.items_count ? t("vitrina.itemsCount", v.items_count) : t(`services.kinds.${v?.type ?? "shop"}`),
   };
});

function contactPhone() {
   if (!vitrina.value?.phone) return;
   track("contact_phone", `v${vitrina.value.id}`);
   callPhone(vitrina.value.phone);
}

function contactTelegram() {
   if (!vitrina.value?.telegram) return;
   track("contact_telegram", `v${vitrina.value.id}`);
   openTelegram(vitrina.value.telegram);
}

/* ----- Ulashish: sayt havolasi (server vitrina rasmi va nomi bilan karta yasaydi: PageMeta) + mini app havolasi ----- */
const TELEGRAM_APP_URL = import.meta.env.VITE_TELEGRAM_APP_URL || "https://t.me/NavoiyElonBot";
const isCopied = ref(false);

async function share() {
   if (!vitrina.value) return;
   // Asosiy havola — sayt sahifasi: Telegram undan vitrina rasmi va nomi bilan karta yasaydi.
   // Matnda mini app havolasi ham bor — Telegram ichida bir bosishda ilovada ochiladi
   const url = `${window.location.origin}/v/${vitrina.value.slug}`;
   const appUrl = `${TELEGRAM_APP_URL}?startapp=v_${vitrina.value.slug}`;
   const text = `${vitrina.value.name} — ${t(`vitrina.types.${vitrina.value.type}`)}\n📱 ${t("product.openInTelegram")}: ${appUrl}`;

   if (isTMA()) {
      postEvent("web_app_open_tg_link", {
         path_full: `/share/url?url=${encodeURIComponent(url)}&text=${encodeURIComponent(text)}`,
      });
      return;
   }
   try {
      if (navigator.share) {
         await navigator.share({ title: vitrina.value.name, text, url });
         return;
      }
      await navigator.clipboard.writeText(`${text}\n${url}`);
      isCopied.value = true;
      setTimeout(() => (isCopied.value = false), 2000);
   } catch {
      // Ulashish oynasi yopildi — xato emas
   }
}

async function load() {
   activeGroup.value = "all";
   await execute(String(route.params.slug));
   // Qidiruvdan kelindi (?item=12) — shu mahsulot darhol ochiladi
   const itemId = Number(route.query.item);
   if (itemId) openedItem.value = vitrina.value?.items?.find((item) => item.id === itemId) ?? null;
}

// Boshqa vitrinaga o'tilganda sahifa qaytadan yaratiladi (App.vue: key = route.path)
onMounted(load);
</script>

<style scoped>
.cover {
   position: relative;
   height: calc(6rem + var(--safe-area-top));
   overflow: hidden;
   background: rgb(var(--tone));
}

.cover-actions {
   position: absolute;
   inset: calc(var(--safe-area-top) + 0.5rem) 0.75rem auto;
   display: flex;
   justify-content: space-between;
}

/* Oq doira tugmalar (bosish maydoni 40px) */
.cover-button {
   display: grid;
   width: 2.5rem;
   height: 2.5rem;
   place-items: center;
   border-radius: 999px;
   background: #ffffff;
   color: #0f172a;
   box-shadow: 0 2px 8px -2px rgb(15 23 42 / 0.2);
   cursor: pointer;
   transition: transform 150ms ease-out;

   &:active {
      transform: scale(0.94);
   }
}

.plaque {
   display: flex;
   min-width: 0;
   min-height: 3.5rem;
   align-items: center;
   gap: 0.625rem;
   padding: 0.625rem 0.75rem;
   border: 1px solid var(--z-border);
   border-radius: 14px;
   background: var(--z-card);
}

button.plaque {
   cursor: pointer;
   transition: background-color 150ms ease-out;

   &:active {
      background: var(--z-muted);
   }
}

.dot {
   width: 0.25rem;
   height: 0.25rem;
   border-radius: 999px;
   background: var(--z-muted-text);
}

.owner-bar {
   display: flex;
   align-items: center;
   gap: 0.75rem;
   border: 1px solid var(--z-border);
   border-radius: var(--z-rounded);
   background: var(--z-card);
   padding: 0.625rem 0.75rem;

   &.is-pending {
      border-color: rgb(245 158 11 / 0.5);
   }

   &.is-rejected {
      border-color: color-mix(in srgb, var(--z-danger) 60%, transparent);
   }
}

.card {
   overflow: hidden;
   border: 1px solid var(--z-border);
   border-radius: 16px;
   background: var(--z-card);
}

.section-chips {
   position: sticky;
   top: 0;
   z-index: 5;
   display: flex;
   gap: 0.5rem;
   margin: 1.25rem -1rem 0;
   padding: 0.625rem 1rem;
   overflow-x: auto;
   background: var(--z-background);
   scrollbar-width: none;

   &::-webkit-scrollbar {
      display: none;
   }
}

.section-chip {
   display: inline-flex;
   height: 2.5rem;
   flex-shrink: 0;
   align-items: center;
   gap: 0.375rem;
   border: 1px solid var(--z-border);
   border-radius: 999px;
   background: var(--z-card);
   padding: 0 0.875rem;
   font-size: 13px;
   font-weight: 600;
   white-space: nowrap;
   cursor: pointer;

   &.is-active {
      border-color: var(--z-primary);
      background: var(--z-primary);
      color: var(--z-primary-foreground);
   }
}
</style>
