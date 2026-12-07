<template>
   <!-- Admin bloklagan hisob tahrirlay ham olmaydi (admin o'zi tahrirlasa — cheklov yo'q) -->
   <BlockedNotice v-if="authStore.user?.blocked_at && authStore.user.role !== 'admin'" />
   <!-- Shapka doim haqiqiy (faqat nom yuklanguncha skelet) — yuklanishdan keyin hech narsa sakramaydi -->
   <main v-else class="h-full flex flex-col">
      <aside class="-mx-4 px-4 pb-3 border-b border-(--z-border)">
         <!-- Sarlavha: "Bo'lim · Ichki bo'lim", o'ngda sahifa amallari (masalan shahar tanlash) -->
         <div class="flex items-center justify-between gap-3 min-h-10">
            <div class="flex items-center gap-1 min-w-0">
               <slot name="back" />
               <h1 v-if="category" class="text-[18px] font-bold leading-tight truncate">{{ title }}</h1>
               <span v-else class="skeleton block h-5 w-44 rounded-full!" />
            </div>
            <slot name="actions" />
         </div>
         <!-- Input fokus olganda klaviaturaga joy bo'shatish uchun yig'iladi -->
         <main :class="[hasFocusedInput ? 'max-h-0' : 'max-h-40']" class="transition-all duration-200 ease-out overflow-hidden">
            <slot name="heading" />
         </main>
      </aside>

      <BaseForm
         v-if="category && inputs.length"
         :submit="submit"
         :input-configs="inputs"
         :submit-label="submitLabel"
         @submit="emit('submitted')"
      >
         <template v-if="$slots['footer-note']" #footer-note><slot name="footer-note" /></template>
      </BaseForm>
      <ProductFormSkeleton v-else class="grow" />
   </main>
</template>

<script setup lang="ts">
import { computed } from "vue";
import BaseForm from "@shared/ui/BaseForm.vue";
import { buildBreadcrumb } from "@shared/modules/helpers";
import { useFocusedInput } from "@shared/composables/useFocusInput";
import { ICategory, InputConfig } from "@shared/types";
import ProductFormSkeleton from "@/features/product/ProductFormSkeleton.vue";
import BlockedNotice from "@/features/auth/BlockedNotice.vue";
import { useAuth } from "@shared/store/useAuth";

/**
 * E'lon formasi karkasi: sarlavha, kategoriya yo'li va forma. Yaratish va tahrirlash sahifalari uchun umumiy.
 * Sahifaga xos qismlar (ma'lumot yuklash, saqlash, saqlangandan keyingi harakat) sahifaning o'zida qoladi.
 */
const props = defineProps<{
   /** Tanlangan kategoriya; null bo'lsa skeleton ko'rsatiladi */
   category: ICategory | null;
   inputs: InputConfig[];
   submit: (values: Record<string, any>) => Promise<void>;
   submitLabel?: string;
}>();

const emit = defineEmits<{ (e: "submitted"): void }>();

const authStore = useAuth();
const { hasFocusedInput } = useFocusedInput();
// Oxirgi ikki daraja: "Avto · Yengil avtomobillar"
const title = computed(() =>
   buildBreadcrumb(props.category)
      .slice(-2)
      .map((item) => item.name)
      .join(" · "),
);
</script>
