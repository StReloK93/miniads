<template>
   <section class="h-full">
      <ProductFormShell :category="selectedCategory" :inputs="formInputs" :submit="submitForm" @submitted="viewCreatedProduct">
         <template #back>
            <PageBackButton :fallback="{ name: 'create-select-category' }" />
         </template>
         <template #heading>
            <CreateSteps :step="2" class="mt-2.5" />

            <!-- "Matn bilan e'lon": nimalar matndan olinmaganini ko'rsatamiz — foydalanuvchi aynan shularni tekshiradi -->
            <div v-if="aiDraft" class="mt-2.5 rounded-[14px] border border-(--z-border) bg-(--z-card) px-3 py-2 text-[12px] leading-snug">
               <p class="flex items-center gap-1.5 font-semibold">
                  <component :is="fromVitrinaId ? Store : Sparkles" class="size-3.5 shrink-0" />
                  {{ fromVitrinaId ? $t("vitrina.publish.filled") : $t("aiDraft.filled") }}
               </p>
               <ul v-if="aiDraft.missing.length" class="mt-1 flex flex-col gap-0.5 text-(--z-muted-text)">
                  <li v-if="aiDraft.missing.includes('district')">• {{ $t("aiDraft.missingDistrict") }}</li>
                  <li v-if="aiDraft.missing.includes('phone')">• {{ $t("aiDraft.missingPhone") }}</li>
                  <li v-if="aiDraft.missing.includes('price') && selectedCategory?.with_price !== false">
                     • {{ $t("aiDraft.missingPrice") }}
                  </li>
               </ul>
            </div>
         </template>

         <!-- Muddat va kanal: e'lon bilan nima bo'lishini joylashdan oldin bilib qo'ysin -->
         <template #footer-note>
            <p v-if="selectedCategory" class="flex items-center justify-center gap-1.5 text-[12px] text-(--z-muted-text) text-center">
               <Info class="size-3.5 shrink-0" />
               {{
                  selectedCategory.is_permanent
                     ? $t("help.createHintPermanent", { channel })
                     : $t("help.createHint", { n: listingDays, channel }, listingDays)
               }}
            </p>
         </template>
      </ProductFormShell>
   </section>
</template>

<script setup lang="ts">
import PageBackButton from "@/layouts/PageBackButton.vue";
import ProductFormShell from "@/features/product/ProductFormShell.vue";
import CreateSteps from "@/features/product/CreateSteps.vue";
import ProductRepo from "@shared/entities/Product/ProductRepo";
import { useRoute, useRouter } from "vue-router";
import { IAiDraftResponse, ICategory, InputConfig } from "@shared/types";
import { computed, onMounted, ref, shallowRef } from "vue";
import { channelName } from "@/features/help/helpLinks";
import { buildProductFormInputs, buildProductPayload } from "@/features/product/useProductForm";
import { useAiDraft } from "@/features/product/aiDraft";
import CategoryRepo from "@shared/entities/Category/CategoryRepo";
import { Info, Sparkles, Store } from "lucide-vue-next";
import { useAuth } from "@shared/store/useAuth";
import { leaveCreateFlow } from "@/modules/navigation";
import { useProfileSummary } from "@/features/profile/useProfileSummary";
import { useBotAccess } from "@/features/notifications/useBotAccess";

const authStore = useAuth();
const { suggestWriteAccess } = useBotAccess();
const route = useRoute();
const router = useRouter();

const selectedCityId = ref<number | null>(null);
const selectedCategory = ref<ICategory | null>(null);

// Server bilan bir xil: muddat ko'rsatilmagan bo'limda 30 kun (Category::DEFAULT_LISTING_DAYS)
const listingDays = computed(() => selectedCategory.value?.listing_duration_days || 30);
// Matnlarda kanal nomi: "@navoiy_elonlaruz kanaliga ham chiqadi"
const channel = channelName || "Telegram";
const formInputs = shallowRef<InputConfig[]>([]);

const createdProduct = ref<{ id?: number | string; title?: string } | null>(null);

// "Matn bilan e'lon" qoralamasi: faqat matn oynasidan (yoki undan keyin bo'lim tanlab) kelinganda
const aiDraftStore = useAiDraft();
const aiDraft = shallowRef<IAiDraftResponse | null>(route.query.ai ? aiDraftStore.current() : null);
// Vitrina mahsulotidan e'lon: AI emas, vitrinaga bog'lanadi ("… vitrinasidan" belgisi)
const fromVitrinaId = aiDraft.value ? aiDraftStore.vitrinaId() : null;

async function submitForm(values: Record<string, any>) {
   const payload = buildProductPayload(values, {
      categoryId: route.params.categoryId as string,
      fallbackDistrictId: selectedCityId.value,
   });
   if (fromVitrinaId) payload.vitrina_id = fromVitrinaId;
   else if (aiDraft.value) payload.via_ai = 1;

   const res = await ProductRepo.store(payload);
   aiDraftStore.clear();
   // Server birinchi raqamni profilga yozdi — keyingi e'lon formasi shu sessiyada ham to'ldirilsin
   if (authStore.user && !authStore.user.phone && payload.phone) {
      authStore.user.phone = payload.phone;
   }
   createdProduct.value = {
      id: res.data?.id,
      // Sarlavha so'ralmaydigan kategoriyada uni server yasaydi
      title: res.data?.title ?? values.title,
   };
}

// E'lon joylandi — darhol e'lon sahifasi; forma sahifalari tarixdan olib tashlanadi, "orqaga" ularni qayta ochmaydi
function viewCreatedProduct() {
   // Profil plitkalari va menyudagi sonlar yangilansin
   useProfileSummary().load();
   // Muddat tugashi va narx haqidagi eslatmalar bot orqali boradi — ruxsatni e'lon joylagach so'raymiz
   suggestWriteAccess();
   if (createdProduct.value?.id) {
      leaveCreateFlow(router, { name: "product-id", params: { id: String(createdProduct.value.id) } });
   } else {
      leaveCreateFlow(router, { name: "my-ads" });
   }
}

onMounted(async () => {
   try {
      Object.keys(localStorage)
         .filter((k) => k.startsWith("miniads_draft_"))
         .forEach((k) => localStorage.removeItem(k));
   } catch {
      // ignore
   }

   const routeCity = route.params.cityId ? Number(route.params.cityId) : null;
   const storedCity = localStorage.getItem("last_selected_city");
   selectedCityId.value = routeCity || authStore.user?.active_district_id || (storedCity ? Number(storedCity) : 1);

   const { data: category } = await CategoryRepo.show(route.params.categoryId as string);
   const draft = aiDraft.value?.draft;
   const inputs = await buildProductFormInputs(category, {
      districtId: selectedCityId.value,
      draft,
      draftImages: aiDraft.value ? aiDraftStore.images() : [],
   });
   formInputs.value = inputs;
   selectedCategory.value = category;
});
</script>
