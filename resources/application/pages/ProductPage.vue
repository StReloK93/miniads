<template>
   <section class="full-page flex flex-col">
      <aside v-if="product" class="grow relative -mt-[calc(var(--safe-area-top)+var(--spacing)*4)]">
         <article ref="scrollContainer" class="absolute inset-0 overflow-y-auto no-scrollbar">
            <main class="relative">
               <swiper
                  v-if="product?.images.length"
                  class="aspect-video w-full"
                  @swiper="(instance) => (heroSwiper = instance)"
                  @slide-change="(instance) => (heroIndex = instance.activeIndex)"
               >
                  <swiper-slide v-for="(image, index) in product.images" :key="image.id">
                     <button
                        type="button"
                        class="h-full w-full cursor-zoom-in"
                        :aria-label="$t('product.photos')"
                        @click="openImagePreview(index)"
                     >
                        <ProductImageView
                           :src="`/storage/${image.src}`"
                           :crop-x="image.crop_x"
                           :crop-y="image.crop_y"
                           :crop-scale="image.crop_scale"
                           class="h-full w-full"
                           :alt="$t('product.photo')"
                        />
                     </button>
                  </swiper-slide>
               </swiper>
               <!-- Rasmsiz e'lon: bo'lim belgisi oq kvadratda va "Bo'lim · Ichki bo'lim" -->
               <div v-else class="px-4 pt-[calc(var(--safe-area-top)+3.75rem)]">
                  <div class="no-photo">
                     <span class="size-14 rounded-2xl bg-(--z-card) grid place-items-center shadow-xs">
                        <component :is="categoryVisual.icon" class="size-6.5 text-(--z-foreground)/70" stroke-width="1.7" />
                     </span>
                     <span class="mt-2.5 px-4 text-[13px] font-medium text-(--z-muted-text) text-center truncate max-w-full">{{ categoryPath }}</span>
                  </div>
               </div>

               <!-- Tepadagi tugmalar: orqaga (faqat brauzerda), ulashish, sevimli — oq doiralar -->
               <div class="absolute inset-x-0 top-[calc(var(--safe-area-top)+0.75rem)] z-10 px-3 flex items-center gap-2">
                  <button v-if="showAppBackButton" type="button" class="hero-button" :aria-label="$t('common.back')" @click="goBackOrHome">
                     <ArrowLeft class="size-5" />
                  </button>
                  <span class="grow" />
                  <button
                     type="button"
                     class="hero-button"
                     :aria-label="isLinkCopied ? $t('product.copied') : $t('product.share')"
                     @click="shareProduct"
                  >
                     <component :is="isLinkCopied ? Check : Share2" class="size-4.5" />
                  </button>
                  <button
                     type="button"
                     class="hero-button"
                     :aria-label="product.is_favorite ? $t('product.unfavorite') : $t('product.favorite')"
                     :aria-pressed="!!product.is_favorite"
                     :disabled="isFavoriteButtonLoading"
                     @click="toggleFavorite"
                  >
                     <Heart class="size-4.5" :class="product.is_favorite ? 'fill-red-500 text-red-500' : ''" />
                  </button>
               </div>

               <!-- Rasm soni va "kattalashtirish" belgisi -->
               <button
                  v-if="product?.images.length"
                  type="button"
                  class="absolute bottom-3 right-3 z-10 h-7 px-2.5 inline-flex items-center gap-1.5 rounded-full bg-black/45 text-white text-xs font-semibold tabular-nums cursor-pointer active:scale-95 transition"
                  :aria-label="$t('product.photos')"
                  @click="openImagePreview(heroIndex)"
               >
                  <Expand class="size-3.5" />
                  {{ heroIndex + 1 }} / {{ product.images.length }}
               </button>
            </main>

            <main class="pt-5 px-4 pb-8 flex flex-col gap-5">
               <!-- "Nima → qancha → qayerda": sarlavha, narx, meta -->
               <div>
                  <h1 class="text-[21px] font-bold leading-snug wrap-break-word">{{ product.title }}</h1>
                  <p
                     v-if="product.price"
                     class="mt-1.5 flex items-center gap-1 text-[24px] font-extrabold tracking-tight tabular-nums"
                     :class="{ 'flex-row-reverse justify-end': product.price_type.position === 'left' }"
                  >
                     <span>{{ formatPrice(product.price) }}</span>
                     <span>{{ product.price_type.type }}</span>
                  </p>
                  <p v-else-if="showNegotiable" class="mt-1.5 text-[20px] font-bold tracking-tight">{{ $t("listingPrice.negotiable") }}</p>
                  <p class="mt-2 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[13px] text-(--z-muted-text)">
                     <span class="inline-flex items-center gap-1"><MapPin class="size-3.5" />{{ product.district?.name || $t("district.region") }}</span>
                     <span aria-hidden="true">·</span>
                     <span>{{ timeAgo((product.published_at || product.created_at)!) }}</span>
                     <span aria-hidden="true">·</span>
                     <span>{{ $t("common.views", { n: viewCount }, product.views_count ?? 0) }}</span>
                     <template v-if="product.is_permanent">
                        <span aria-hidden="true">·</span>
                        <span class="inline-flex items-center gap-1"><InfinityIcon class="size-3.5" />{{ $t("listing.permanent") }}</span>
                     </template>
                  </p>
               </div>

               <!-- Muddati tugagan / sotilgan: sevimlidan ochilgan — raqami kerak bo'lishi mumkin, sokin eslatma -->
               <p
                  v-if="product.is_expired"
                  class="-mt-1 flex items-start gap-2 rounded-xl border border-(--z-border) bg-(--z-card) px-3 py-2.5 text-[13px] leading-snug text-(--z-muted-text)"
               >
                  <component :is="product.sold_at ? CircleCheck : CircleOff" class="size-4 mt-px shrink-0" />
                  {{ $t(product.sold_at ? "product.inactiveSold" : "product.inactiveExpired") }}
               </p>

               <!-- Xususiyatlar -->
               <section v-if="product.parameter_values.length" class="card divide-y divide-(--z-border)">
                  <div v-for="v in product.parameter_values" :key="v.id" class="flex justify-between gap-4 px-4 py-2.5 text-[14px]">
                     <span class="text-(--z-muted-text)">{{ v.parameter.title }}</span>
                     <span class="font-medium text-right">
                        {{ v.display_value ?? v.value }}
                        <template v-if="displayUnit(v.parameter)"> {{ displayUnit(v.parameter) }}</template>
                     </span>
                  </div>
               </section>

               <!-- Izoh -->
               <section v-if="product.description" class="card px-4 py-3">
                  <h2 class="text-[13px] font-semibold text-(--z-muted-text) mb-1">{{ $t("product.note") }}</h2>
                  <p class="text-[15px] leading-relaxed whitespace-pre-line wrap-break-word select-text">{{ product.description }}</p>
               </section>

               <!-- Sotuvchi: kartasiz, oddiy qator -->
               <div>
                  <div class="flex items-center gap-3">
                     <span class="size-10 shrink-0 rounded-full bg-(--z-border) grid place-items-center text-sm font-bold text-(--z-muted-text)">
                        {{ product.user.name?.[0] }}
                     </span>
                     <span class="min-w-0 leading-4">
                        <span class="block font-medium truncate">{{ product.user.name }}</span>
                        <span class="block text-xs text-(--z-muted-text) truncate">
                           {{ chatUsername ? `@${chatUsername}` : $t("product.contactByPhone") }}
                        </span>
                     </span>
                  </div>

                  <!-- Sotuvchining vitrinalari (3 tagacha): boshqa mahsulotlari va doimiy biznes sahifalari -->
                  <RouterLink
                     v-for="sellerVitrina in product.seller_vitrinas ?? []"
                     :key="sellerVitrina.id"
                     :to="{ name: 'vitrina', params: { slug: sellerVitrina.slug } }"
                     class="mt-3 flex items-center gap-3 rounded-2xl border border-(--z-border) bg-(--z-card) p-3 active:bg-(--z-muted)"
                  >
                     <VitrinaAvatar :vitrina="sellerVitrina" class="size-11 text-base" />
                     <span class="min-w-0 grow">
                        <span class="block text-xs text-(--z-muted-text)">{{ $t("vitrina.sellerHas") }}</span>
                        <span class="flex items-center gap-1 text-sm font-semibold">
                           <span class="truncate">{{ sellerVitrina.name }}</span>
                           <VitrinaVerified v-if="sellerVitrina.is_verified" class="size-4" />
                        </span>
                        <span v-if="sellerVitrina.items_count" class="block text-xs text-(--z-muted-text)">
                           {{ $t("vitrina.itemsTotal", { n: sellerVitrina.items_count }, sellerVitrina.items_count) }}
                        </span>
                     </span>
                     <ChevronRight class="size-4 shrink-0 text-(--z-muted-text)" />
                  </RouterLink>
               </div>

               <!-- Shikoyat — kamdan-kam kerak: ko'zga tashlanmaydigan, lekin topiladigan joyda -->
               <button
                  v-if="!isOwnProduct"
                  type="button"
                  class="self-start -my-1 min-h-10 inline-flex items-center gap-1.5 text-[13px] text-(--z-muted-text) cursor-pointer active:opacity-70"
                  @click="openReport"
               >
                  <Flag class="size-3.5" />
                  {{ $t("product.report") }}
               </button>

               <!-- Sotuvchining boshqa e'lonlari: oddiy e'lon kartalari karuselda -->
               <section v-if="product.seller_products?.length" class="mt-3">
                  <SectionHeader
                     :title="$t('product.sellerOther', { name: product.user.name })"
                     :to="sellerVitrinaSlug ? { name: 'vitrina', params: { slug: sellerVitrinaSlug } } : undefined"
                     :count="product.seller_products_count ?? product.seller_products.length"
                  />
                  <!-- Kartalar soni oyna emas, ramka kengligiga qarab (kompyuterda ilova 500px ramkada) -->
                  <swiper v-bind="carousel" class="w-full">
                     <swiper-slide v-for="item in product.seller_products" :key="item.id" class="h-auto">
                        <ProductCard :product="item" class="h-full" />
                     </swiper-slide>
                  </swiper>
               </section>

               <!-- O'xshash e'lonlar -->
               <section v-if="product.similar_products?.length" class="mt-3">
                  <SectionHeader
                     :title="$t('product.similar')"
                     :to="product.category_id ? { name: 'category', params: { id: product.category_id } } : undefined"
                  />
                  <swiper v-bind="carousel" class="w-full">
                     <swiper-slide v-for="item in product.similar_products" :key="item.id" class="h-auto">
                        <ProductCard :product="item" class="h-full" />
                     </swiper-slide>
                  </swiper>
               </section>
            </main>
         </article>
      </aside>
      <!-- Agar e'lon yuklanayotgan bo'lsa -->
      <aside v-else-if="isFirstLoading" class="grow overflow-hidden" aria-hidden="true">
         <!-- Haqiqiy sahifa tartibida: rasm, sarlavha, narx, meta, xususiyatlar kartasi, izoh, sotuvchi -->
         <div class="skeleton aspect-video rounded-none! -mt-[calc(var(--safe-area-top)+var(--spacing)*4)]"></div>
         <main class="pt-5 px-4 flex flex-col gap-5">
            <div>
               <span class="skeleton block h-5 w-4/5 rounded-full!"></span>
               <span class="skeleton block h-6 w-36 mt-3 rounded-full!"></span>
               <span class="skeleton block h-3.5 w-3/5 mt-3 rounded-full!"></span>
            </div>
            <div class="card divide-y divide-(--z-border)">
               <div v-for="n in 3" :key="n" class="flex justify-between gap-4 px-4 py-3">
                  <span class="skeleton block h-3.5 w-24 rounded-full!"></span>
                  <span class="skeleton block h-3.5 w-20 rounded-full!"></span>
               </div>
            </div>
            <div class="card px-4 py-3 flex flex-col gap-2">
               <span class="skeleton block h-3 w-12 rounded-full!"></span>
               <span class="skeleton block h-3.5 w-full rounded-full!"></span>
               <span class="skeleton block h-3.5 w-2/3 rounded-full!"></span>
            </div>
            <div class="flex items-center gap-3">
               <span class="skeleton block size-10 rounded-full!"></span>
               <span class="flex flex-col gap-1.5">
                  <span class="skeleton block h-3.5 w-28 rounded-full!"></span>
                  <span class="skeleton block h-3 w-20 rounded-full!"></span>
               </span>
            </div>
         </main>
      </aside>

      <!-- Agar e'lon topilmasa yoki muddati tugagan bo'lsa -->
      <aside v-else class="grow flex flex-col justify-between p-6">
         <div class="flex items-center justify-between">
            <button
               v-if="showAppBackButton"
               type="button"
               @click="goBackOrHome"
               class="p-2 -ml-2 rounded-full text-(--z-muted-text) hover:text-(--z-foreground) active:bg-(--z-card)"
               :aria-label="$t('common.back')"
            >
               <ArrowLeft class="size-6" />
            </button>
            <span class="text-xs text-(--z-muted-text) font-medium">Mini Ads</span>
         </div>

         <div class="flex flex-col items-center text-center my-auto px-2">
            <div
               class="w-20 h-20 rounded-full bg-amber-500/10 text-amber-500 flex items-center justify-center mb-5 border border-amber-500/20 shadow-inner"
            >
               <AlertCircle class="size-10" />
            </div>
            <h2 class="text-xl font-bold mb-2">{{ $t("product.notFound") }}</h2>
            <p class="text-sm text-(--z-muted-text) max-w-xs leading-relaxed mb-8">{{ $t("product.notFoundHint") }}</p>

            <div class="w-full flex flex-col gap-3">
               <BaseButton @click="router.push({ name: 'home' })" severity="primary" class="w-full py-3">
                  <template #icon>
                     <Home class="size-4" />
                  </template>
                  {{ $t("common.home") }}
               </BaseButton>
               <BaseButton @click="router.push({ name: 'search' })" severity="secondary" class="w-full py-3">
                  <template #icon>
                     <Search class="size-4" />
                  </template>
                  {{ $t("product.searchOther") }}
               </BaseButton>
            </div>
         </div>

         <div class="py-2"></div>
      </aside>

      <!-- Pastda doim: "Yozish" (kulrang) + "Qo'ng'iroq qilish" (qora, kengroq) -->
      <aside v-if="product && (chatUsername || phoneNumber)" class="px-4 pt-3 border-t border-(--z-border) bg-(--z-card) flex gap-2.5">
         <BaseButton
            v-if="chatUsername"
            :severity="phoneNumber ? 'secondary' : 'primary'"
            :class="phoneNumber ? 'basis-2/5' : 'grow'"
            @click="openSellerChat(product)"
         >
            <template #icon><MessageCircle class="size-4.5 mr-1.5" /></template>
            {{ $t("product.write") }}
         </BaseButton>
         <BaseButton v-if="phoneNumber" severity="primary" class="grow" :title="phoneTitle" @click="callPhone(phoneNumber)">
            <template #icon><Phone class="size-4.5 mr-1.5" /></template>
            {{ $t("product.call") }}
         </BaseButton>
      </aside>
      <aside v-else-if="isFirstLoading" class="px-4 pt-3 border-t border-(--z-border) flex gap-2.5">
         <div class="skeleton h-12 basis-2/5"></div>
         <div class="skeleton h-12 grow"></div>
      </aside>

      <ReportDrawer v-if="product" :open="isReportOpen" :product-id="product.id" @close="isReportOpen = false" />

      <ImageLightbox
         v-if="product?.images.length"
         v-model="previewIndex"
         :images="previewImages"
         @slide="(index) => heroSwiper?.slideTo(index, 0)"
      />
   </section>
</template>

<script setup lang="ts">
import { formatPrice, formatProductPrice, timeAgo } from "@shared/modules/formatters";
import { useCategoryTheme } from "@/features/category/categoryTheme";
import { isTMA } from "@tma.js/bridge";
import ProductRepo from "@shared/entities/Product/ProductRepo";
import ProductImageView from "@shared/ui/ProductImageView.vue";
import BaseButton from "@shared/ui/BaseButton.vue";
import ProductCard from "@/features/product/ProductCard.vue";
import { FreeMode } from "swiper/modules";
import SectionHeader from "@/features/home/SectionHeader.vue";
import ImageLightbox from "@/features/product/ImageLightbox.vue";
import { Swiper, SwiperSlide } from "swiper/vue";
import type { Swiper as SwiperType } from "swiper";
import { useRoute, useRouter } from "vue-router";
import { useFetchDecorator } from "@shared/composables/useFetch";
import { computed, onMounted, ref, shallowRef } from "vue";
import { IProduct } from "@shared/types";
import { buildBreadcrumb, preloadImages } from "@shared/modules/helpers";
import ReportDrawer from "@/features/product/ReportDrawer.vue";
import VitrinaAvatar from "@/features/vitrina/VitrinaAvatar.vue";
import VitrinaVerified from "@/features/vitrina/VitrinaVerified.vue";
import { useAuth } from "@shared/store/useAuth";
import { displayUnit } from "@shared/modules/productSpecs";
import { t } from "@shared/i18n";
import {
   AlertCircle,
   ArrowLeft,
   Check,
   ChevronRight,
   CircleCheck,
   CircleOff,
   Expand,
   Flag,
   Heart,
   Share2,
   Home,
   MapPin,
   MessageCircle,
   Phone,
   Search,
   Infinity as InfinityIcon,
} from "lucide-vue-next";
import FavoriteRepo from "@shared/entities/Favorite/FavoriteRepo";
import { requireAuth } from "@/features/auth/requireAuth";
import { goBack, showAppBackButton } from "@/modules/navigation";
import { track } from "@/modules/activity";
import { postEvent } from "@tma.js/bridge";

const route = useRoute();
const router = useRouter();
const scrollContainer = ref<HTMLElement | null>(null);

const { data: product, execute: executeProduct, isFirstLoading } = useFetchDecorator<IProduct>(ProductRepo.show);
// "Hammasi" — e'lon bog'langan vitrina, bo'lmasa sotuvchining birinchi vitrinasi
const sellerVitrinaSlug = computed(() => product.value?.vitrina?.slug ?? product.value?.seller_vitrinas?.[0]?.slug ?? null);

// Kartadagi bilan bir xil: asosiy bo'lim belgisi (nomdan taxmin qilinmaydi)
const categoryTheme = useCategoryTheme();
const categoryVisual = computed(() => categoryTheme(product.value?.category));
// "Avto · Yengil avtomobillar"
const categoryPath = computed(() =>
   buildBreadcrumb(product.value?.category)
      .slice(-2)
      .map((item) => item.name)
      .join(" · ") || t("product.noPhoto"),
);

function goBackOrHome() {
   goBack(router);
}

const isImagesReady = ref(false);
const previewIndex = ref<number | null>(null);
const heroSwiper = shallowRef<SwiperType | null>(null);

// Pastdagi karusellar: 1.25 karta (keyingisi chetdan ko'rinib turadi), kengroq ramkada ko'proq
const carousel = {
   slidesPerView: 1.25,
   spaceBetween: 12,
   modules: [FreeMode],
   breakpointsBase: "container" as const,
   breakpoints: {
      560: { slidesPerView: 1.6, spaceBetween: 12 },
      760: { slidesPerView: 2.2, spaceBetween: 14 },
   },
};
const heroIndex = ref(0);

// Preview original rasmni ko'rsatadi (galereyadagi crop'siz)
const previewImages = computed(() =>
   (product.value?.images ?? []).map((image) => ({ id: image.id, src: `/storage/${image.src}` })),
);

function openImagePreview(index: number) {
   previewIndex.value = index;
}

function callPhone(phone: string) {
   track("contact_phone", product.value?.id);
   // Bazada 93-123-45-67 ko'rinishida — qo'ng'iroq uchun to'liq xalqaro raqam
   const digits = phone.replace(/\D/g, "");
   if (digits.length === 9) phone = `+998${digits}`;
   if (isTMA()) {
      window.open(`tel:${phone}`);
   } else {
      window.location.href = `tel:${phone}`;
   }
}

const isBotProduct = computed(() => {
   const username = product.value?.user?.username?.toLowerCase();
   return username === "telegramassistent" || username === "telegram_bot";
});

// Kanaldan olingan e'londa raqam bo'lmasa, "telefon" o'rnida muallifning @nick'i turadi
const contactNick = computed(() => {
   const phone = product.value?.phone?.trim() ?? "";
   return phone.startsWith("@") ? phone.slice(1) : null;
});
const phoneNumber = computed(() => (product.value?.phone && !contactNick.value ? product.value.phone : null));
// Kompyuterda sichqoncha tugma ustida turganda raqam ko'rinadi: +998 93-123-45-67
const phoneTitle = computed(() => {
   const phone = phoneNumber.value;
   if (!phone) return undefined;
   return phone.replace(/\D/g, "").length === 9 ? `+998 ${phone}` : phone;
});
// Kimga yozish: e'londagi @nick, bo'lmasa e'lon egasining username'i (bot akkauntiga emas)
const chatUsername = computed(
   () => contactNick.value || (!isBotProduct.value ? product.value?.user?.username?.trim().replace(/^@/, "") : null) || null,
);

function openSellerChat(product: IProduct) {
   const username = chatUsername.value;

   if (!username) return;
   track("contact_telegram", product.id);

   const text = t("product.chatGreeting", { title: product.title });

   const pathFull = `${username}?text=${encodeURIComponent(text)}`;

   if (!isTMA()) {
      // Brauzerda: Telegram ilovasi yoki web.telegram orqali ochiladi
      window.open(`https://t.me/${pathFull}`, "_blank", "noopener");
      return;
   }

   postEvent("web_app_open_tg_link", {
      // iOS'da path_full "/" bilan boshlanmasa havola ochilmaydi (Android kechiradi)
      path_full: `/${pathFull}`,
   });
}

const viewCount = computed(() => {
   const count = product.value?.views_count ?? 0;

   if (count >= 1_000_000) {
      const value = Math.floor(count / 100_000) / 10; // 1.2M
      return `${Number.isInteger(value) ? value.toFixed(0) : value}M`;
   }

   if (count >= 1_000) {
      const value = Math.floor(count / 100) / 10; // 1.5K
      return `${Number.isInteger(value) ? value.toFixed(0) : value}K`;
   }

   return count;
});

const authStore = useAuth();
const isOwnProduct = computed(() => !!product.value && authStore.user?.id === product.value.user_id);
// Narx ko'rsatiladigan bo'limda narx yozilmagan bo'lsa — "Kelishiladi"
const showNegotiable = computed(() => !!product.value && !product.value.price && product.value.category?.with_price !== false);

/* ---------- Ulashish va shikoyat ---------- */

// Telegram'da ochiladigan havola: bot e'lonni to'g'ridan-to'g'ri mini app'da ochadi (app.ts → startapp=product_ID)
const TELEGRAM_APP_URL = import.meta.env.VITE_TELEGRAM_APP_URL || "https://t.me/NavoiyElonBot";
const isLinkCopied = ref(false);
const isReportOpen = ref(false);

async function shareProduct() {
   if (!product.value) return;
   // Asosiy havola — sayt sahifasi: Telegram undan rasm, sarlavha va narxli karta yasaydi (server: PageMeta).
   // Matnda mini app havolasi ham bor — Telegram ichida bir bosishda ilovada ochiladi
   const url = `${window.location.origin}/product/${product.value.id}`;
   const appUrl = `${TELEGRAM_APP_URL}?startapp=product_${product.value.id}`;
   const price = formatProductPrice(product.value.price, product.value.price_type, "");
   const text = `${price ? `${product.value.title} — ${price}` : product.value.title}\n📱 ${t("product.openInTelegram")}: ${appUrl}`;

   // Telegram ichida — tanish "kimga yuborish" oynasi
   if (isTMA()) {
      postEvent("web_app_open_tg_link", {
         path_full: `/share/url?url=${encodeURIComponent(url)}&text=${encodeURIComponent(text)}`,
      });
      return;
   }

   try {
      if (navigator.share) {
         await navigator.share({ title: product.value.title, text, url });
         return;
      }
      await navigator.clipboard.writeText(`${text}\n${url}`);
      isLinkCopied.value = true;
      setTimeout(() => (isLinkCopied.value = false), 2000);
   } catch {
      // Foydalanuvchi ulashish oynasini yopdi — xato emas
   }
}

function openReport() {
   if (!requireAuth()) return;
   isReportOpen.value = true;
}

const isFavoriteButtonLoading = ref(false);

async function toggleFavorite() {
   if (!product.value || !requireAuth()) return;
   isFavoriteButtonLoading.value = true;

   if (product.value.is_favorite) {
      await FavoriteRepo.delete(product.value.id).finally(() => {
         isFavoriteButtonLoading.value = false;
      });
   } else {
      await FavoriteRepo.store(product.value.id).finally(() => {
         isFavoriteButtonLoading.value = false;
      });
   }
   product.value.is_favorite = !product.value.is_favorite;
}

async function loadProduct(id: string | number | string[]) {
   try {
      isImagesReady.value = false;
      await executeProduct(id);
      if (product.value?.images?.length) {
         const imageUrls = product.value.images.flatMap((img) => [`/storage/${img.src}`]);
         await preloadImages(imageUrls);
      }

      setTimeout(() => {
         isImagesReady.value = true;
      }, 350);
   } catch (error) {
      console.warn("E'lon topilmadi yoki yuklanmadi:", error);
   }
}

// Boshqa e'longa o'tilganda sahifa qaytadan yaratiladi (App.vue: key = route.path) — shu yetarli
onMounted(async () => {
   if (route.params.id) {
      await loadProduct(route.params.id);
   }
});
</script>

<style scoped>
.no-photo {
   display: flex;
   height: 170px;
   flex-direction: column;
   align-items: center;
   justify-content: center;
   border: 1px solid var(--z-border);
   border-radius: 18px;
   background: var(--z-muted);
}

/* Rasm/plashka ustidagi oq doira tugmalar (bosish maydoni 40px) */
.hero-button {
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

   &:disabled {
      opacity: 0.7;
   }
}

.card {
   overflow: hidden;
   border: 1px solid var(--z-border);
   border-radius: 16px;
   background: var(--z-card);
}
</style>
