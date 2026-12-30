<template>
   <!-- Yoqish/o'chirish: butun qator bosiladi -->
   <BaseSwitch v-if="kind === 'toggle'" :model-value="Boolean(modelValue)" class="min-h-11" @update:model-value="emit('update:modelValue', $event)">
      <span class="block text-sm font-medium">{{ label }}</span>
      <span v-if="hint" class="block text-[13px] text-(--z-muted-text)">{{ hint }}</span>
   </BaseSwitch>

   <div v-else class="grid gap-1.5">
      <label v-if="label" class="text-sm font-medium" :for="id">{{ label }}</label>

      <template v-if="kind === 'file'">
         <div v-if="typeof modelValue === 'string' && modelValue" class="flex items-center gap-2.5 text-[13px] text-(--z-muted-text)">
            <img :src="modelValue" alt="" class="size-10 rounded-lg bg-(--z-muted) object-contain p-1" />
            Hozirgi rasm
         </div>
         <input
            :id="id"
            :class="INPUT"
            class="cursor-pointer file:mr-3 file:rounded-md file:border-0 file:bg-(--z-muted) file:px-2.5 file:py-1 file:text-[13px] file:text-(--z-foreground)"
            type="file"
            accept=".svg,image/svg+xml"
            @change="onFileChange"
         />
      </template>

      <FieldSelect
         v-else-if="kind === 'select'"
         :model-value="modelValue"
         :options="options"
         placeholder="Tanlang"
         @update:model-value="emit('update:modelValue', $event)"
      />

      <input
         v-else-if="kind === 'tags'"
         :id="id"
         :class="INPUT"
         type="text"
         :value="Array.isArray(modelValue) ? modelValue.join(', ') : ''"
         :placeholder="placeholder"
         @input="onTagsInput"
      />

      <input
         v-else
         :id="id"
         :class="INPUT"
         :type="kind"
         :value="modelValue ?? ''"
         :placeholder="placeholder"
         :min="min"
         :max="max"
         @input="onValueInput"
      />

      <p v-if="error" class="text-[13px] text-(--z-danger)">{{ error }}</p>
      <p v-else-if="hint" class="text-[13px] text-(--z-muted-text)">{{ hint }}</p>
   </div>
</template>

<script lang="ts">
export type AdminFieldOption = string | number | { value: string; label: string };
</script>

<script setup lang="ts">
import BaseSwitch from "@shared/ui/BaseSwitch.vue";
import FieldSelect from "@shared/ui/FieldSelect.vue";

// Telefonda 16px: undan kichik bo'lsa, iOS maydonga bosilganda sahifani kattalashtirib yuboradi
const INPUT =
   "w-full min-h-11 rounded-xl border border-(--z-border) bg-(--z-field-background) px-3.5 py-2 text-base sm:text-sm text-(--z-foreground) placeholder:text-(--z-muted-text) outline-none transition-colors focus:border-(--z-foreground)";

withDefaults(
   defineProps<{
      id?: string;
      label?: string;
      kind?: "text" | "number" | "select" | "toggle" | "tags" | "file";
      modelValue?: unknown;
      placeholder?: string;
      options?: AdminFieldOption[];
      min?: number;
      max?: number;
      /** Maydon ostidagi kichik izoh */
      hint?: string;
      error?: string;
   }>(),
   {
      kind: "text",
      options: () => [],
   },
);
const emit = defineEmits<{ (event: "update:modelValue", value: unknown): void }>();

function onValueInput(event: Event) {
   const input = event.target as HTMLInputElement;
   emit("update:modelValue", input.type === "number" ? (input.value === "" ? "" : Number(input.value)) : input.value);
}

function onFileChange(event: Event) {
   const file = (event.target as HTMLInputElement).files?.[0];
   if (file) emit("update:modelValue", file);
}

function onTagsInput(event: Event) {
   emit(
      "update:modelValue",
      (event.target as HTMLInputElement).value
         .split(",")
         .map((item) => item.trim())
         .filter(Boolean),
   );
}
</script>
