<template>
   <ProductCard
      :product="product"
      :show-favorite="false"
      :show-category="false"
      :inactive="!isActive"
      time-field="published_at"
   >
      <!-- Qolgan kunlar va amallar -->
      <template #footer>
         <div class="mt-3 pt-3 border-t border-(--z-border) flex flex-col gap-2.5" @click.stop>
            <!-- Natija: ko'pchilik e'lonni kanalda ko'radi — ikkala son alohida turadi -->
            <dl class="flex justify-between gap-2 text-center">
               <div v-for="item in results" :key="item.label" class="flex min-w-0 grow basis-0 flex-col-reverse">
                  <dt class="text-[11px] leading-tight text-(--z-muted-text)">{{ $t(item.label) }}</dt>
                  <dd class="text-[15px] leading-tight font-bold tabular-nums">{{ item.value.toLocaleString("ru-RU") }}</dd>
               </div>
            </dl>
            <div class="flex items-center justify-between gap-3">
               <!-- Egasi "Sotildi" deb to'xtatgan (qayta faollashtirsa yo'qoladi) -->
               <p v-if="product.sold_at && !isActive" class="inline-flex items-center gap-1 text-[12px] font-medium text-[#15803D]">
                  <CircleCheck class="size-3.5" /> {{ $t("myAds.soldBadge") }}
               </p>
               <ListingDaysLeft
                  v-else-if="product.days"
                  :current="product.days.current"
                  :max="product.days.max"
                  :permanent="product.days.permanent"
               />
               <!-- Kam ishlatiladigan amallar: to'xtatish/faollashtirish va o'chirish — ikonka bilan -->
               <BaseButtonGroup class="shrink-0 ml-auto" size="sm" :options="options" />
            </div>
            <div class="flex gap-2">
               <!-- Tugayotgan e'lon — uzaytirish; faol — ko'tarish; o'chiq — faollashtirish -->
               <BaseButton
                  class="grow"
                  size="sm"
                  :severity="canExtend || !isActive ? 'primary' : 'secondary'"
                  :loading="extending"
                  @click="isActive && !canExtend ? emit('bump', product) : emit(isActive ? 'extend' : 'activate', product)"
               >
                  <template #icon><component :is="isActive && !canExtend ? ArrowUp : RefreshCw" class="size-4 mr-1.5" /></template>
                  {{ mainLabel }}
               </BaseButton>
               <BaseButton class="grow" size="sm" severity="secondary" @click="router.push({ name: 'edit-product', params: { product_id: product.id } })">
                  <template #icon><Pen class="size-4 mr-1.5" /></template>
                  {{ $t("myAds.edit") }}
               </BaseButton>
            </div>
         </div>
      </template>
   </ProductCard>
</template>

<script setup lang="ts">
import { useRouter } from "vue-router";
import { ArrowUp, Pen, EyeOff, Trash2, CircleCheck, RefreshCw } from "lucide-vue-next";
import { useI18n } from "vue-i18n";
import BaseButton from "@shared/ui/BaseButton.vue";
import BaseButtonGroup, { ButtonOption } from "@shared/ui/BaseButtonGroup.vue";
import ListingDaysLeft from "@/features/profile/ListingDaysLeft.vue";
import ProductCard from "@/features/product/ProductCard.vue";
import { IProduct } from "@shared/types";
import { computed } from "vue";

const router = useRouter();

const props = defineProps<{
   product: IProduct;
   /** Uzaytirish so'rovi ketyapti */
   extending?: boolean;
}>();

const emit = defineEmits<{
   (e: "deActivate", product: IProduct): void;
   (e: "activate", product: IProduct): void;
   (e: "delete", product: IProduct): void;
   (e: "extend", product: IProduct): void;
   (e: "bump", product: IProduct): void;
}>();

const { t } = useI18n();

// Shuncha kun (yoki kamroq) qolsa "Uzaytirish" tugmasi chiqadi — eslatma ham shu oraliqda keladi
const EXTEND_DAYS = 3;

const isActive = computed(() => Boolean(props.product.days?.permanent) || (props.product.days?.current ?? 0) > 0);

const canExtend = computed(
   () => isActive.value && !props.product.days?.permanent && (props.product.days?.current ?? 0) <= EXTEND_DAYS,
);

const results = computed(() => {
   const { views_count, channel_views, contacts_count } = props.product;
   return [
      { label: "myAds.resultApp", value: views_count ?? 0 },
      // Kanalga chiqmagan e'londa ko'rsatilmaydi
      ...(channel_views != null ? [{ label: "myAds.resultChannel", value: channel_views }] : []),
      { label: "myAds.resultContacts", value: contacts_count ?? 0 },
   ];
});

// Uzaytirish to'liq muddatga: "7 kunga uzaytirish"
const mainLabel = computed(() => {
   if (!isActive.value) return t("myAds.activate");
   if (canExtend.value) return t("myAds.extendFor", { n: props.product.days?.max ?? 7 });
   return t("myAds.bump");
});

const options = computed(() => {
   const items: ButtonOption[] = [
      {
         value: "delete",
         icon: Trash2,
         class: "text-rose-500 hover:text-rose-600 focus:bg-rose-500/10",
         onClick: () => {
            emit("delete", props.product);
         },
      },
   ];

   if (isActive.value) {
      items.unshift({
         value: "deactivate",
         icon: EyeOff,
         onClick: () => {
            emit("deActivate", props.product);
         },
      });
   }

   return items;
});
</script>
