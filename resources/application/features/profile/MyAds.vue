<template>
   <NavigationPageDecorator :header-class="['border-b', 'border-(--z-border)']">
      <template #header>
         <!-- Bosh sahifa uslubida: qutilarsiz, yengil sarlavha + bir qator statistika -->
         <div class="flex items-start justify-between gap-3 mb-3">
            <div class="min-w-0">
               <div class="flex items-center gap-1">
                  <PageBackButton :fallback="{ name: 'profile' }" />
                  <h1 class="font-bold text-[20px]">{{ $t("myAds.title") }}</h1>
               </div>
               <!-- Yuklanguncha "0 marta" deb yolg'on raqam ko'rsatmaymiz -->
               <p class="mt-0.5 inline-flex items-center gap-1 text-xs text-(--z-muted-text) tabular-nums">
                  <Eye class="size-3.5 shrink-0" />
                  <template v-if="products">{{ viewedText }}</template>
                  <span v-else class="h-3 w-24 rounded-full bg-(--z-muted) animate-pulse" />
               </p>
            </div>
            <RouterLink :to="{ name: 'create-select-category' }" :aria-label="$t('myAds.new')">
               <BaseButton icon-only rounded severity="secondary" size="sm">
                  <template #icon><Plus class="size-4.5" /></template>
               </BaseButton>
            </RouterLink>
         </div>

         <!-- Faqat admin: o'z e'lonlari yoki Telegram assistent qo'ygan e'lonlar -->
         <div v-if="isAdmin" class="flex gap-1 p-1 mb-3 rounded-full bg-(--z-muted)/60 text-xs font-medium">
            <button
               v-for="item in (['me', 'bot'] as const)"
               :key="item"
               type="button"
               class="flex-1 h-8 rounded-full cursor-pointer transition"
               :class="owner === item ? 'bg-(--z-card) text-(--z-foreground) shadow-sm' : 'text-(--z-muted-text)'"
               @click="owner = item"
            >
               {{ item === "me" ? $t("myAds.ownerMe") : $t("myAds.ownerBot") }}
            </button>
         </div>

         <!-- Faol / O'chiq — segment; o'ngda saralash -->
         <nav class="flex items-center gap-2 pb-3">
            <div class="segment" role="tablist">
               <button
                  v-for="(tab, index) in tabs"
                  :key="tab.label"
                  type="button"
                  role="tab"
                  :aria-selected="activeTab === index"
                  class="segment-item"
                  :class="{ 'is-active': activeTab === index }"
                  @click="activeTab = index"
               >
                  {{ $t(tab.label) }}
                  <span class="opacity-60 tabular-nums">{{ products ? tab.count : "·" }}</span>
               </button>
            </div>

            <button
               v-if="currentList.length > 1"
               type="button"
               class="ml-auto inline-flex items-center gap-1 min-h-10 px-1 text-[12px] font-medium text-(--z-muted-text) cursor-pointer"
               @click="nextSort"
            >
               <ArrowDownUp class="size-3.5" />
               {{ sortLabel ? $t(sortLabel) : "" }}
            </button>
         </nav>
      </template>

      <template #content>
         <BaseModal
            :open="isOpen"
            :title="modalParams.title"
            :description="modalParams.description"
            :confirm-text="modalParams.confirmText"
            :cancel-text="modalParams.cancelText"
            :danger="modalParams.status === 'delete'"
            :show-buttons="modalParams.status !== 'deActivate'"
            @close="closeModal"
            @confirm="modalParams.confirm"
         >
            <template #icon>
               <component
                  :is="modalParams.icon"
                  class="size-5"
                  :class="{ 'text-rose-500': modalParams.status === 'delete' }"
               />
            </template>
            <div v-if="modalParams.product">
               <h3
                  class="font-medium text-2xl text-center py-4 rounded-(--z-rounded)"
                  :class="[
                     modalParams.status === 'delete'
                        ? 'text-rose-500'
                        : modalParams.status === 'deActivate'
                        ? 'inactive'
                        : 'text-(--z-primary)',
                  ]"
               >
                  {{ modalParams.product?.title }}
               </h3>
               <!-- To'xtatishda: sotildimi yoki boshqa sabab (platforma orqali sotilganlar statistikasi) -->
               <div v-if="modalParams.status === 'deActivate'" class="flex flex-col gap-2 mt-2">
                  <BaseButton class="w-full" type="button" :loading="isDeactivating" @click="confirmDeactivate(true)">
                     ✅ {{ $t("myAds.sold") }}
                  </BaseButton>
                  <BaseButton class="w-full" type="button" severity="glass" :loading="isDeactivating" @click="confirmDeactivate(false)">
                     {{ $t("myAds.otherReason") }}
                  </BaseButton>
                  <button type="button" class="h-9 text-sm text-(--z-muted-text) cursor-pointer" @click="closeModal">
                     {{ $t("common.cancel") }}
                  </button>
               </div>
            </div>
         </BaseModal>

         <!-- Muddati tugayotganlar: ixcham eslatma; bosilsa ular ro'yxat boshiga chiqadi -->
         <button
            v-if="activeTab === 0 && expiringCount && sort !== 'expiring'"
            type="button"
            class="mb-3 inline-flex items-center gap-1.5 h-8 pl-2.5 pr-3 rounded-full bg-amber-500/10 text-xs font-medium text-amber-700 dark:text-amber-300 cursor-pointer transition active:scale-95"
            @click="sort = 'expiring'"
         >
            <Clock class="size-3.5" />
            {{ $t("myAds.expiring", expiringCount) }}
         </button>

         <!-- Ko'tarish rad etilsa (kuniga bir marta) — qisqa xabar -->
         <Transition name="fade">
            <p v-if="notice" class="mb-3 rounded-[14px] bg-(--z-secondary) px-3 py-2.5 text-[13px]" role="status">{{ notice }}</p>
         </Transition>

         <!-- Ko'p e'loni borlar uchun: nom bo'yicha qidirish -->
         <label v-if="currentList.length > 5 || searchText" class="field gap-2 mb-3">
            <Search class="size-4 shrink-0 text-(--z-muted-text)" />
            <input
               v-model="searchText"
               type="search"
               :placeholder="$t('myAds.searchPlaceholder')"
               class="w-full min-w-0 bg-transparent outline-none text-(--z-foreground) placeholder:text-(--z-muted-text)"
            />
         </label>

         <Transition mode="out-in">
            <main v-if="isLoading && !products" class="flex flex-col gap-2.5">
               <ProductCardSkeleton v-for="n in 3" :key="n" with-footer />
            </main>

            <div v-else-if="visibleList.length" :key="activeTab" class="flex flex-col gap-2.5">
               <ProfileProductCard
                  v-for="product in visibleList"
                  :key="product.id"
                  :product="product"
                  @deActivate="deActivateProduct"
                  :extending="extendingId === product.id"
                  @activate="activateProduct"
                  @delete="deleteProduct"
                  @extend="extendProduct"
                  @bump="extendProduct"
               />
            </div>

            <div v-else :key="`empty-${activeTab}`" class="flex flex-col justify-center items-center py-14 text-center">
               <div class="size-14 mb-3 rounded-full grid place-items-center bg-(--z-card) border border-(--z-border)">
                  <Megaphone class="size-6 text-(--z-muted-text)" />
               </div>
               <template v-if="searchText">
                  <h3 class="font-semibold mb-1">{{ $t("common.notFound") }}</h3>
                  <p class="text-sm text-(--z-muted-text)">{{ $t("myAds.noMatch", { query: searchText }) }}</p>
               </template>
               <template v-else-if="activeTab === 0">
                  <h3 class="font-semibold mb-1">{{ $t("myAds.noActive") }}</h3>
                  <p class="text-sm text-(--z-muted-text) max-w-64 mb-4">{{ $t("myAds.noActiveHint") }}</p>
                  <RouterLink :to="{ name: 'create-select-category' }">
                     <BaseButton size="sm">{{ $t("common.postAd") }}</BaseButton>
                  </RouterLink>
               </template>
               <template v-else>
                  <h3 class="font-semibold mb-1">{{ $t("myAds.noInactive") }}</h3>
                  <p class="text-sm text-(--z-muted-text) max-w-64">{{ $t("myAds.noInactiveHint") }}</p>
               </template>
            </div>
         </Transition>
      </template>
   </NavigationPageDecorator>
</template>

<script setup lang="ts">
import ProductCardSkeleton from "@/features/product/ProductCardSkeleton.vue";
import ProfileProductCard from "@/features/profile/ProfileProductCard.vue";
import NavigationPageDecorator from "@/layouts/NavigationPageDecorator.vue";
import PageBackButton from "@/layouts/PageBackButton.vue";
import { useProfileSummary } from "@/features/profile/useProfileSummary";
import ProductRepo from "@shared/entities/Product/ProductRepo";

import BaseModal from "@shared/ui/BaseModal.vue";
import BaseButton from "@shared/ui/BaseButton.vue";

import { matchesUzbek } from "@shared/modules/uzbekText";
import { useFetchDecorator } from "@shared/composables/useFetch";
import { IProduct } from "@shared/types";
import { ArrowDownUp, Clock, Eye, EyeOff, Megaphone, Plus, Search, Trash2 } from "lucide-vue-next";
import { computed, nextTick, onMounted, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import { useAuth } from "@shared/store/useAuth";

const { t } = useI18n();

// Shuncha kun qolgan e'lon "tugayapti" deb ogohlantiriladi
const EXPIRING_DAYS = 3;

const isOpen = ref(false);
const activeTab = ref(0);
const searchText = ref("");
const sort = ref<"new" | "views" | "expiring">("new");

// Bitta so'rov: barcha e'lonlar; tablar va statistika shundan hisoblanadi (tab almashganda kutish yo'q)
const { data: products, execute: fetchProducts, isLoading } = useFetchDecorator<IProduct[]>(ProductRepo.myAds);

// Admin Telegram assistent (bot) qo'ygan e'lonlarni ham shu yerda boshqaradi
const authStore = useAuth();
const isAdmin = computed(() => authStore.user?.role === "admin");
const owner = ref<"me" | "bot">("me");
const reload = () => fetchProducts("all", owner.value === "bot" ? "bot" : undefined);
watch(owner, () => {
   searchText.value = "";
   products.value = null;
   reload();
});

const isActive = (product: IProduct) => Boolean(product.days?.permanent) || (product.days?.current ?? 0) > 0;
// Muddatsiz e'lonning muddati tugamaydi — "tugashi yaqin" tartibida oxirida turadi
const daysLeft = (product: IProduct) => (product.days?.permanent ? Infinity : (product.days?.current ?? 0));
const activeProducts = computed(() => (products.value ?? []).filter(isActive));
const expiredProducts = computed(() => (products.value ?? []).filter((p) => !isActive(p)));
const currentList = computed(() => (activeTab.value === 0 ? activeProducts.value : expiredProducts.value));

const expiringCount = computed(() => activeProducts.value.filter((p) => daysLeft(p) <= EXPIRING_DAYS).length);

const tabs = computed(() => [
   { label: "myAds.active", count: activeProducts.value.length },
   { label: "myAds.inactive", count: expiredProducts.value.length },
]);

// Sarlavha ostida: "Ilovada 120, kanalda 2 450 marta ko'rilgan"
const viewedText = computed(() => {
   const sum = (pick: (product: IProduct) => number) => (products.value ?? []).reduce((total, product) => total + pick(product), 0);
   const app = sum((product) => product.views_count ?? 0);
   const channel = sum((product) => product.channel_views ?? 0);
   const format = (value: number) => value.toLocaleString("ru-RU");

   return channel
      ? t("myAds.viewedBoth", { app: format(app), channel: format(channel) })
      : t("myAds.viewed", { n: format(app) }, app);
});
const allViews = (product: IProduct) => (product.views_count ?? 0) + (product.channel_views ?? 0);

const sortOptions = computed(() => [
   { id: "new" as const, label: "sort.new" },
   { id: "views" as const, label: "myAds.mostViewed" },
   ...(activeTab.value === 0 ? [{ id: "expiring" as const, label: "myAds.endingSoon" }] : []),
]);

const sortLabel = computed(() => sortOptions.value.find((o) => o.id === sort.value)?.label);

// Kichik tugma: har bosishda keyingi tartib (select ochib o'tirmaslik uchun)
function nextSort() {
   const options = sortOptions.value;
   const index = options.findIndex((o) => o.id === sort.value);
   sort.value = options[(index + 1) % options.length].id;
}

// O'chiq tabda "tugashi yaqin" ma'nosiz
watch(activeTab, (tab) => {
   if (tab === 1 && sort.value === "expiring") sort.value = "new";
});

const visibleList = computed(() => {
   const list = currentList.value.filter((p) => matchesUzbek(searchText.value, p.title));

   if (sort.value === "views") return [...list].sort((a, b) => allViews(b) - allViews(a));
   if (sort.value === "expiring") return [...list].sort((a, b) => daysLeft(a) - daysLeft(b));
   return list;
});

const modalParams = ref({
   status: "deActivate" as "deActivate" | "activate" | "delete",
   title: "",
   description: "",
   showButtons: false,
   icon: Eye,
   confirmText: t("common.save"),
   cancelText: t("common.close"),
   product: null as IProduct | null,
   confirm: async () => {},
});

function deActivateProduct(product: IProduct) {
   modalParams.value = {
      status: "deActivate",
      title: t("myAds.deactivateTitle"),
      description: t("myAds.soldQuestion"),
      showButtons: false,
      icon: EyeOff,
      confirmText: t("myAds.deactivate"),
      product: product,
      cancelText: t("common.cancel"),
      // Tugmalar modal ichida: confirmDeactivate(sold)
      confirm: async () => {},
   };
   nextTick();
   isOpen.value = true;
}

const isDeactivating = ref(false);

async function confirmDeactivate(sold: boolean) {
   const product = modalParams.value.product;
   if (!product) return;
   isDeactivating.value = true;
   try {
      await ProductRepo.deactivate(product.id, sold);
      await reload();
      isOpen.value = false;
   } finally {
      isDeactivating.value = false;
   }
}

function activateProduct(product: IProduct) {
   modalParams.value = {
      status: "activate",
      title: t("myAds.activateTitle"),
      description: t("myAds.activateText"),
      showButtons: true,
      icon: Eye,
      product: product,
      confirmText: t("myAds.activate"),
      cancelText: t("common.cancel"),
      confirm: async () => {
         await ProductRepo.activate(product.id);
         await reload();
         isOpen.value = false;
      },
   };
   nextTick();
   isOpen.value = true;
}

// Uzaytirish tasdiqsiz: zararsiz amal, natija kartada darhol ko'rinadi ("30 kun qoldi")
const extendingId = ref<number | null>(null);

const notice = ref("");
let noticeTimer: ReturnType<typeof setTimeout> | null = null;

function showNotice(text: string) {
   notice.value = text;
   if (noticeTimer) clearTimeout(noticeTimer);
   noticeTimer = setTimeout(() => (notice.value = ""), 3500);
}

/** Uzaytirish va ko'tarish — bitta amal: muddat yangilanadi, e'lon lenta boshiga chiqadi */
async function extendProduct(product: IProduct) {
   if (extendingId.value) return;
   extendingId.value = product.id;
   try {
      await ProductRepo.activate(product.id);
      await reload();
      useProfileSummary().load();
   } catch (error: any) {
      showNotice(error?.response?.data?.message || t("common.saveError"));
   } finally {
      extendingId.value = null;
   }
}

function deleteProduct(product: IProduct) {
   modalParams.value = {
      status: "delete",
      title: t("myAds.deleteTitle"),
      description: t("myAds.deleteText"),
      showButtons: true,
      icon: Trash2,
      product: product,
      confirmText: t("myAds.deleteForever"),
      cancelText: t("common.cancel"),
      confirm: async () => {
         await ProductRepo.delete(product.id);
         await reload();
         isOpen.value = false;
      },
   };
   nextTick();
   isOpen.value = true;
}

function resetModalParams() {
   modalParams.value = {
      status: "deActivate",
      title: "",
      description: "",
      icon: EyeOff,
      product: null,
      showButtons: false,
      confirmText: t("common.save"),
      cancelText: t("common.close"),
      confirm: async () => {},
   };
}

function closeModal() {
   isOpen.value = false;
   setTimeout(() => resetModalParams(), 500);
}

onMounted(reload);
</script>

<style scoped>
/* Bosh sahifadagi bo'lim chiplari bilan bir xil shakl; faoli — to'q */
.segment {
   display: inline-flex;
   gap: 0.25rem;
   padding: 0.25rem;
   border-radius: 999px;
   background: var(--z-secondary);
}

.segment-item {
   display: inline-flex;
   height: 2.5rem;
   align-items: center;
   gap: 0.375rem;
   padding: 0 1rem;
   border-radius: 999px;
   color: var(--z-muted-text);
   font-size: 13px;
   font-weight: 600;
   cursor: pointer;
   transition:
      background-color 150ms ease-out,
      color 150ms ease-out;

   &.is-active {
      background: var(--z-card);
      color: var(--z-foreground);
      box-shadow: 0 1px 3px rgb(15 23 42 / 0.1);
   }
}

.fade-enter-active,
.fade-leave-active {
   transition: opacity 200ms ease-out;
}
.fade-enter-from,
.fade-leave-to {
   opacity: 0;
}
</style>
