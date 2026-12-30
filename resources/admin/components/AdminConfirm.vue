<template>
   <BaseModal
      :open="modelValue !== null"
      :title="shown?.title"
      :description="shown?.description"
      :confirm-text="shown?.confirmText"
      cancel-text="Bekor qilish"
      :danger="shown?.danger"
      @close="emit('update:modelValue', null)"
      @confirm="confirm"
   >
      <template #icon><component :is="shown?.danger ? TriangleAlert : CircleHelp" class="size-5" /></template>
      <div class="grid gap-3">
         <p v-if="shown?.note" class="adm-note">{{ shown.note }}</p>
         <textarea v-if="shown?.input" v-model="text" class="adm-input" rows="3" :placeholder="shown.input" />
         <label v-if="shown?.checkbox" class="flex min-h-11 cursor-pointer items-center gap-3 text-sm select-none">
            <input v-model="checked" type="checkbox" class="size-4.5 accent-(--z-primary)" />{{ shown.checkbox }}
         </label>
      </div>
   </BaseModal>
</template>

<script setup lang="ts">
import { ref, watch } from "vue";
import { CircleHelp, TriangleAlert } from "lucide-vue-next";
import BaseModal from "@shared/ui/BaseModal.vue";

/** Tasdiq so'raydigan yagona oyna. Qizil tugma faqat shu yerda — qatorlarda va oynalarda emas. */
export type ConfirmState = {
   title: string;
   description?: string;
   note?: string;
   confirmText: string;
   danger?: boolean;
   /** Qo'shimcha belgi: "e'lonlarini ham arxivlash" */
   checkbox?: string;
   /** Matn so'ralsa — maydon ichidagi namuna */
   input?: string;
   run: (answer: { checked: boolean; text: string }) => unknown;
};

const props = defineProps<{ modelValue: ConfirmState | null }>();
const emit = defineEmits<{ (e: "update:modelValue", value: null): void }>();

// Yopilish animatsiyasida matn yo'qolib qolmasin
const shown = ref<ConfirmState | null>(null);
const checked = ref(false);
const text = ref("");

watch(
   () => props.modelValue,
   (state) => {
      if (!state) return;
      shown.value = state;
      checked.value = false;
      text.value = "";
   },
   { immediate: true },
);

function confirm() {
   const state = props.modelValue;
   emit("update:modelValue", null);
   state?.run({ checked: checked.value, text: text.value.trim() });
}
</script>
