<template>
   <NavigationPageDecorator>
      <template #content>
         <BaseModal
            :open="isLogoutOpen"
            :title="$t('profile.logout')"
            :description="$t('profile.logoutText')"
            :confirm-text="$t('profile.logoutConfirm')"
            @close="isLogoutOpen = false"
            @confirm="logout"
         >
            <template #icon><LogOut class="size-5" /></template>
         </BaseModal>

         <div class="flex flex-col gap-7 pt-1 pb-6">
            <!--
               Hisob kartasi — sahifaning yagona "katta" elementi: kim ekanligi va uchta asosiy son.
               Sonlar bosiladi: har biri o'z sahifasini ochadi.
            -->
            <section class="card">
               <div class="flex items-center gap-3.5 px-4 pt-4 pb-3.5">
                  <img v-if="user.photo_url && isImagesReady" :src="user.photo_url" class="size-16 shrink-0 rounded-full object-cover" alt="" />
                  <span v-else-if="user.photo_url" class="size-16 shrink-0 rounded-full! skeleton inline-block" />
                  <span v-else class="size-16 shrink-0 rounded-full bg-(--z-secondary) grid place-items-center text-[20px] font-bold">
                     <template v-if="initials">{{ initials }}</template>
                     <Camera v-else class="size-5.5 text-(--z-muted-text)" />
                  </span>
                  <div class="min-w-0">
                     <h1 class="text-[20px] font-bold leading-tight truncate">{{ user.name }}</h1>
                     <p class="mt-1 text-[13px] text-(--z-muted-text) truncate">
                        {{ user.username ? `@${user.username}` : $t("profile.noUsername") }}
                     </p>
                     <p v-if="cityName" class="mt-0.5 inline-flex items-center gap-1 text-[13px] text-(--z-muted-text)">
                        <MapPin class="size-3.5" />{{ cityName }}
                     </p>
                  </div>
               </div>

<!-- Asosiy bo'limlar aniq qatorlar: ikonka va nom bilan — "Sevimlilar" ham darrov topiladi -->
               <nav class="border-t border-(--z-border) divide-y divide-(--z-border)">
                  <RouterLink v-for="item in shortcuts" :key="item.to" :to="{ name: item.to }" class="row">
                     <span class="relative size-9 shrink-0 grid place-items-center rounded-[10px] bg-(--z-secondary)">
                        <component :is="item.icon" class="size-4.5" />
                        <span
                           v-if="item.alert"
                           class="absolute -top-0.5 -right-0.5 size-2.5 rounded-full bg-[#EA580C] ring-2 ring-(--z-card)"
                           role="status"
                           :aria-label="item.alert"
                        />
                     </span>
                     <span class="grow min-w-0 truncate">{{ item.label }}</span>
                     <span v-if="!summary" class="h-3.5 w-8 rounded-full bg-(--z-muted) animate-pulse" />
                     <span v-else class="shrink-0 text-[14px] tabular-nums" :class="item.valueClass ?? 'text-(--z-muted-text)'">{{ item.value }}</span>
                     <ChevronRight class="size-4 shrink-0 text-(--z-muted-text)" />
                  </RouterLink>
               </nav>
            </section>

            <!-- Muddati tugayotgan e'lonlar: sababi va yo'li bitta qatorda -->
            <RouterLink v-if="hasExpiring" :to="{ name: 'my-ads' }" class="card row -mt-4">
               <Clock class="size-4.5 shrink-0 text-[#EA580C]" />
               <span class="grow text-[14px]">{{ $t("profile.expiringNotice", { n: summary?.stats.expiring ?? 0 }, summary?.stats.expiring ?? 0) }}</span>
               <ChevronRight class="size-4 shrink-0 text-(--z-muted-text)" />
            </RouterLink>

            <AdminMessageList />

            <section>
               <h2 class="section-title">{{ $t("profile.savedSearches") }}</h2>
               <SavedSearchList />
            </section>

            <section>
               <h2 class="section-title">{{ $t("profile.messages") }}</h2>
               <div class="card divide-y divide-(--z-border)">
                  <!-- Bot yoza olmasa — sozlamalar foydasiz; avval ruxsat -->
                  <div v-if="!authStore.user?.bot_can_message" class="px-4 py-3 flex items-center gap-3">
                     <BotMessageSquare class="size-4.5 shrink-0 text-[#EA580C]" />
                     <p class="grow text-[13px] text-(--z-muted-text) leading-snug">{{ $t("profile.botNoAccess") }}</p>
                     <BaseButton size="sm" :loading="isRequestingAccess" @click="allowMessages">{{ $t("profile.allow") }}</BaseButton>
                  </div>
                  <div v-for="option in notifyOptions" :key="option.field" class="px-4 py-3">
                     <BaseSwitch
                        :model-value="option.value"
                        :disabled="savingField === option.field"
                        @update:model-value="saveSetting(option.field, $event)"
                     >
                        <span class="block text-[15px]">{{ $t(option.label) }}</span>
                        <span class="block mt-0.5 text-[12px] text-(--z-muted-text)">{{ $t(option.hint) }}</span>
                     </BaseSwitch>
                  </div>
               </div>
            </section>

            <section>
               <h2 class="section-title">{{ $t("profile.settings") }}</h2>
               <ul class="card divide-y divide-(--z-border)">
                  <li class="px-4 py-3">
                     <form class="flex items-center gap-3 min-h-10" @submit.prevent="savePhone">
                        <Phone class="size-4.5 shrink-0 text-(--z-muted-text)" />
                        <label class="grow min-w-0">
                           <span class="block text-[12px] text-(--z-muted-text)">{{ $t("profile.phone") }}</span>
                           <span class="flex items-center gap-1.5 text-[15px]">
                              <span class="text-(--z-muted-text)">+998</span>
                              <input
                                 v-model="phoneDraft"
                                 type="tel"
                                 inputmode="tel"
                                 placeholder="93-123-45-67"
                                 class="grow min-w-0 bg-transparent outline-none"
                                 @input="phoneDraft = formatPhone(phoneDraft)"
                              />
                           </span>
                        </label>
                        <BaseButton v-if="phoneChanged" type="submit" size="sm" :loading="savingField === 'phone'">{{ $t("common.save") }}</BaseButton>
                        <Check v-else-if="phoneSaved" class="size-4.5 text-[#15803D]" />
                     </form>
                     <p class="mt-1 pl-7.5 text-[12px] text-(--z-muted-text)">{{ $t("profile.phoneHint") }}</p>
                  </li>
                  <li>
                     <button type="button" class="row w-full" @click="sheet = 'language'">
                        <Languages class="size-4.5 text-(--z-muted-text)" />
                        <span class="grow text-left">{{ $t("profile.language") }}</span>
                        <span class="text-[14px] text-(--z-muted-text)">{{ currentLanguage }}</span>
                        <ChevronRight class="size-4 text-(--z-muted-text)" />
                     </button>
                  </li>
                  <li>
                     <button type="button" class="row w-full" @click="sheet = 'theme'">
                        <SunMoon class="size-4.5 text-(--z-muted-text)" />
                        <span class="grow text-left">{{ $t("profile.theme") }}</span>
                        <span class="text-[14px] text-(--z-muted-text)">{{ currentTheme }}</span>
                        <ChevronRight class="size-4 text-(--z-muted-text)" />
                     </button>
                  </li>
               </ul>
            </section>

            <section>
               <h2 class="section-title">{{ $t("profile.help") }}</h2>
               <ul class="card divide-y divide-(--z-border)">
                  <li>
                     <RouterLink :to="{ name: 'help' }" class="row">
                        <CircleHelp class="size-4.5 text-(--z-muted-text)" />
                        <span class="grow">{{ $t("help.title") }}</span>
                        <ChevronRight class="size-4 text-(--z-muted-text)" />
                     </RouterLink>
                  </li>
                  <li v-if="summary?.support_username">
                     <button type="button" class="row w-full" @click="openSupport(summary.support_username)">
                        <LifeBuoy class="size-4.5 text-(--z-muted-text)" />
                        <span class="grow text-left">{{ $t("profile.support") }}</span>
                        <ChevronRight class="size-4 text-(--z-muted-text)" />
                     </button>
                  </li>
                  <li>
                     <button type="button" class="row w-full" @click="openUrl(privacyUrl)">
                        <ShieldCheck class="size-4.5 text-(--z-muted-text)" />
                        <span class="grow text-left">{{ $t("profile.rules") }}</span>
                        <ChevronRight class="size-4 text-(--z-muted-text)" />
                     </button>
                  </li>
                  <li v-if="authStore.user?.role === 'admin'">
                     <a href="/admin" class="row">
                        <LayoutDashboard class="size-4.5 text-(--z-muted-text)" />
                        <span class="grow">{{ $t("profile.adminPanel") }}</span>
                        <ChevronRight class="size-4 text-(--z-muted-text)" />
                     </a>
                  </li>
               </ul>
            </section>

            <!-- Brauzerda (Telegram login) chiqish; Mini App ichida kerak emas — Telegram hisobiga bog'liq -->
            <button
               v-if="!inTelegram"
               type="button"
               class="self-center min-h-10 px-4 inline-flex items-center gap-2 rounded-full text-[14px] font-medium text-(--z-danger) cursor-pointer active:bg-(--z-muted) disabled:opacity-60"
               :disabled="isLoggingOut"
               @click="isLogoutOpen = true"
            >
               <LogOut class="size-4" />
               {{ $t("profile.logout") }}
            </button>
         </div>

         <!-- Til va mavzu: pastdan chiqadigan tanlov ro'yxati -->
         <BottomSheet :open="sheet !== null" :title="sheet === 'language' ? $t('profile.language') : $t('profile.theme')" @close="sheet = null">
            <ul class="flex flex-col">
               <li v-for="option in sheetOptions" :key="option.value">
                  <button type="button" class="option" :aria-pressed="option.selected" @click="pick(option.value)">
                     <component :is="option.icon" v-if="option.icon" class="size-4.5 text-(--z-muted-text)" />
                     <span class="grow text-left" :class="{ 'font-semibold': option.selected }">{{ option.label }}</span>
                     <Check v-if="option.selected" class="size-5" />
                  </button>
               </li>
            </ul>
         </BottomSheet>
      </template>
   </NavigationPageDecorator>
</template>

<script setup lang="ts">
import { computed, inject, onMounted, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { isTMA, postEvent } from "@tma.js/bridge";
import {
   BotMessageSquare,
   Camera,
   Check,
   ChevronRight,
   CircleHelp,
   Clock,
   Laptop,
   MapPin,
   Moon,
   Sun,
   Languages,
   LayoutDashboard,
   LifeBuoy,
   LogOut,
   Heart,
   Megaphone,
   Phone,
   Store,
   ShieldCheck,
   SunMoon,
} from "lucide-vue-next";
import NavigationPageDecorator from "@/layouts/NavigationPageDecorator.vue";
import BaseModal from "@shared/ui/BaseModal.vue";
import BaseButton from "@shared/ui/BaseButton.vue";
import BaseSwitch from "@shared/ui/BaseSwitch.vue";
import BottomSheet from "@/layouts/BottomSheet.vue";
import { applyLocale, LOCALES, type Locale } from "@shared/i18n";
import { useTheme, type ThemeMode } from "@shared/composables/useTheme";
import SavedSearchList from "@/features/notifications/SavedSearchList.vue";
import AdminMessageList from "@/features/notifications/AdminMessageList.vue";
import { useSavedSearches } from "@/features/notifications/useSavedSearches";
import { useBotAccess } from "@/features/notifications/useBotAccess";
import ProfileRepo from "@shared/entities/Profile/ProfileRepo";
import { useProfileSummary } from "@/features/profile/useProfileSummary";
import { VITRINA_STATUS } from "@/features/vitrina/vitrinaKit";
import { preloadImages } from "@shared/modules/helpers";
import { useAuth } from "@shared/store/useAuth";

const { t, locale } = useI18n();
const userData: any = inject("userData");
const authStore = useAuth();
const inTelegram = isTMA();
const savedSearches = useSavedSearches();
const { ensureWriteAccess } = useBotAccess();

// Ism va username bazadagi foydalanuvchidan; rasm faqat Mini App'da (Telegram beradi)
const user = computed(() => ({
   name: authStore.user?.name,
   username: authStore.user?.username,
   photo_url: inTelegram ? userData?.tgWebAppData?.user?.photo_url : null,
}));

const initials = computed(() =>
   (user.value.name || "")
      .split(" ")
      .filter(Boolean)
      .slice(0, 2)
      .map((part: string) => part[0].toUpperCase())
      .join(""),
);

const cityName = computed(() => authStore.user?.active_district?.name ?? null);

/* ---------- Statistika va kuzatuvlar (bitta so'rov, menyu bilan umumiy) ---------- */

const { summary, hasExpiring, load: loadSummary } = useProfileSummary();

// Hisob kartasidagi uchta qator: E'lonlarim, Sevimlilar, Vitrinalarim — o'ngda son yoki holat
const shortcuts = computed(() => {
   const counts = summary.value?.stats;
   const vitrinas = summary.value?.vitrinas ?? [];
   // Bittasi — uning holati; bir nechta — muhimi oldin (rad etilgan, tekshiruvdagi), hammasi ochiq bo'lsa — soni
   const status = (["rejected", "pending"] as const).find((s) => vitrinas.some((v) => v.status === s))
      ?? (vitrinas.length === 1 ? "approved" : null);
   const vitrinaValue = !vitrinas.length
      ? { value: t("profile.tiles.vitrinaCreate"), valueClass: "text-(--z-foreground) font-medium" }
      : status
        ? { value: t(VITRINA_STATUS[status].label), valueClass: VITRINA_STATUS[status].class }
        : { value: String(vitrinas.length) };

   return [
      {
         to: "my-ads",
         icon: Megaphone,
         label: t("profile.tiles.myAds"),
         value: t("profile.tiles.adsActive", { n: counts?.active ?? 0 }, counts?.active ?? 0),
         alert: hasExpiring.value ? t("profile.tiles.expiring") : null,
      },
      { to: "favorites", icon: Heart, label: t("profile.tiles.favorites"), value: String(counts?.favorites ?? 0) },
      {
         // Hali yo'q — to'g'ridan-to'g'ri yaratishga; bor bo'lsa — ro'yxat (u yerdan yana ochish mumkin)
         to: vitrinas.length ? "my-vitrinas" : "my-vitrina",
         icon: Store,
         label: vitrinas.length > 1 ? t("vitrina.mineList") : t("profile.tiles.vitrina"),
         ...vitrinaValue,
      },
   ] as { to: string; icon: typeof Store; label: string; value: string; valueClass?: string; alert?: string | null }[];
});

/* ---------- Til va mavzu (pastki oyna) ---------- */

const { theme, setTheme } = useTheme();
const sheet = ref<"language" | "theme" | null>(null);

const themeOptions = [
   { value: "light" as ThemeMode, icon: Sun, label: "theme.light" },
   { value: "system" as ThemeMode, icon: Laptop, label: "theme.system" },
   { value: "dark" as ThemeMode, icon: Moon, label: "theme.dark" },
];

const currentLanguage = computed(() => LOCALES.find((item) => item.code === locale.value)?.label ?? "");
const currentTheme = computed(() => t(themeOptions.find((item) => item.value === theme.value)?.label ?? "theme.system"));

const sheetOptions = computed(() =>
   sheet.value === "language"
      ? LOCALES.map((item) => ({ value: item.code as string, label: item.label, icon: null, selected: locale.value === item.code }))
      : themeOptions.map((item) => ({ value: item.value as string, label: t(item.label), icon: item.icon, selected: theme.value === item.value })),
);

/**
 * Til tanlovi eslab qolinadi; sahifa qayta yuklanadi — kategoriya, shahar nomlari serverdan yangi tilda kelsin
 * (LanguageSwitcher bilan bir xil).
 */
function pick(value: string) {
   if (sheet.value === "language") {
      sheet.value = null;
      if (locale.value === value) return;
      applyLocale(value as Locale, true);
      window.location.reload();
      return;
   }
   setTheme(value as ThemeMode);
   sheet.value = null;
}

/* ---------- Bildirishnomalar ---------- */

const isRequestingAccess = ref(false);
const savingField = ref<string | null>(null);

type NotifyField = "notify_saved_searches" | "notify_expiry" | "notify_price_drop";

const notifyOptions = computed(() =>
   [
      { field: "notify_saved_searches", value: !!authStore.user?.notify_saved_searches, label: "profile.notifySaved", hint: "profile.notifySavedHint" },
      { field: "notify_expiry", value: !!authStore.user?.notify_expiry, label: "profile.notifyExpiry", hint: "profile.notifyExpiryHint" },
      // Standart holatda yoqilgan (null ham "yoqilgan")
      { field: "notify_price_drop", value: authStore.user?.notify_price_drop !== false, label: "profile.notifyPriceDrop", hint: "profile.notifyPriceDropHint" },
   ] as { field: NotifyField; value: boolean; label: string; hint: string }[],
);

async function allowMessages() {
   isRequestingAccess.value = true;
   try {
      const allowed = await ensureWriteAccess();
      // Brauzerda so'rab bo'lmaydi: botni ochib /start bosish kerak
      if (!allowed && !inTelegram) {
         window.open(`${import.meta.env.VITE_TELEGRAM_APP_URL || "https://t.me/NavoiyElonBot"}?start=notify`, "_blank");
      }
   } finally {
      isRequestingAccess.value = false;
   }
}

async function saveSetting(field: NotifyField | "phone", value: boolean | string | null) {
   savingField.value = field;
   try {
      const { data } = await ProfileRepo.update({ [field]: value });
      authStore.user = data;
   } finally {
      savingField.value = null;
   }
}

/* ---------- Asosiy telefon ---------- */

// Forma bilan bir xil ko'rinish: 93-123-45-67
function formatPhone(value: string) {
   const digits = value.replace(/\D/g, "").replace(/^998/, "").slice(0, 9);
   const parts = [digits.slice(0, 2), digits.slice(2, 5), digits.slice(5, 7), digits.slice(7, 9)].filter(Boolean);
   return parts.join("-");
}

const phoneDraft = ref(authStore.user?.phone ?? "");
const phoneSaved = ref(false);
const phoneChanged = computed(() => phoneDraft.value !== (authStore.user?.phone ?? ""));
watch(phoneDraft, () => (phoneSaved.value = false));

async function savePhone() {
   const value = phoneDraft.value.replace(/\D/g, "").length === 9 ? phoneDraft.value : null;
   if (phoneDraft.value && !value) return;
   await saveSetting("phone", value);
   phoneSaved.value = true;
}

/* ---------- Yordam ---------- */

const privacyUrl = `${window.location.origin}/privacy`;

function openUrl(url: string) {
   if (inTelegram) postEvent("web_app_open_link", { url });
   else window.open(url, "_blank", "noopener");
}

function openSupport(username: string) {
   if (inTelegram) postEvent("web_app_open_tg_link", { path_full: `/${username}` });
   else window.open(`https://t.me/${username}`, "_blank", "noopener");
}

/* ---------- Chiqish ---------- */

const isLogoutOpen = ref(false);
const isLoggingOut = ref(false);

async function logout() {
   isLoggingOut.value = true;
   try {
      await authStore.logout();
   } finally {
      isLoggingOut.value = false;
      isLogoutOpen.value = false;
   }
}

const isImagesReady = ref(false);

onMounted(async () => {
   // Har ochilishda yangilanadi (e'lon joylangan, sevimliga qo'shilgan bo'lishi mumkin)
   loadSummary().then(() => {
      // Kuzatuvlar ro'yxati ham shu javobda — alohida so'rov shart emas
      if (summary.value) savedSearches.items.value = summary.value.saved_searches;
   });

   if (user.value.photo_url) {
      await preloadImages([user.value.photo_url]);
   }
   isImagesReady.value = true;
});
</script>

<style scoped>
.section-title {
   margin: 0 0 0.625rem 0.125rem;
   font-size: 16px;
   font-weight: 700;
}

.card {
   overflow: hidden;
   border: 1px solid var(--z-border);
   border-radius: 16px;
   background: var(--z-card);
}

.option {
   display: flex;
   width: 100%;
   min-height: 3.25rem;
   align-items: center;
   gap: 0.75rem;
   padding: 0 0.25rem;
   border-bottom: 1px solid var(--z-border);
   font-size: 15px;
   cursor: pointer;
   transition: opacity 150ms ease-out;

   &:active {
      opacity: 0.6;
   }
}

li:last-child > .option {
   border-bottom: 0;
}

.row {
   display: flex;
   min-height: 3.25rem;
   align-items: center;
   gap: 0.75rem;
   padding: 0 1rem;
   font-size: 15px;
   cursor: pointer;
   transition: background-color 150ms ease-out;

   &:active {
      background: var(--z-muted);
   }
}
</style>
