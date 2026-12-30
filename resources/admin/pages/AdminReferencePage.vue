<template>
   <AdminPage :error="error" :retry="load">
      <template #actions><BaseButton @click="openForm(null)">Qo'shish</BaseButton></template>

      <AdminSkeleton v-if="loading && !items.length" />
      <p v-else-if="!items.length" class="adm-empty">Ro'yxat bo'sh.</p>
      <ul v-else class="adm-list">
         <li v-for="item in items" :key="item.id">
            <button type="button" class="adm-row" @click="openForm(item)">
               <span class="adm-row-main">
                  <span class="adm-row-title">{{ item.name }}</span>
                  <span class="adm-row-meta">{{ details(item) }}</span>
               </span>
            </button>
         </li>
      </ul>

      <AdminSheet :open="formOpen" :title="editing ? editing.name : isCity ? 'Yangi shahar' : 'Yangi narx turi'" @close="formOpen = false">
         <form :id="FORM_ID" class="adm-section gap-4!" @submit.prevent="save">
            <p v-if="formError" class="adm-alert" role="alert">{{ formError }}</p>
            <label class="adm-field">
               <span>{{ isCity ? "Shahar nomi" : "Nomi" }}</span>
               <input v-model="form.name" class="adm-input" required />
            </label>
            <template v-if="!isCity">
               <label class="adm-field">
                  <span>Narx yonidagi yozuv</span>
                  <input v-model="form.type" class="adm-input" placeholder="so'm/oy yoki $" />
               </label>
               <AdminOptions
                  label="Qayerda turadi"
                  :model-value="form.position"
                  :options="POSITIONS"
                  @update:model-value="(position) => (form.position = position as Position)"
               />
            </template>
            <!-- Tarjimalar: ilova shu tilda ochilganda ko'rinadi; bo'sh qolsa — o'zbekchasi -->
            <div class="grid grid-cols-2 gap-3">
               <label class="adm-field"><span>Ruscha</span><input v-model="form.ru" class="adm-input" lang="ru" /></label>
               <label class="adm-field"><span>Inglizcha</span><input v-model="form.en" class="adm-input" lang="en" /></label>
            </div>
            <button v-if="editing" type="button" class="adm-link" @click="askDelete(editing)">
               {{ isCity ? "Shaharni o'chirish" : "Narx turini o'chirish" }}
            </button>
         </form>
         <template #actions>
            <BaseButton severity="secondary" :disabled="saving" @click="formOpen = false">Bekor qilish</BaseButton>
            <BaseButton type="submit" :form="FORM_ID" :loading="saving" :disabled="!form.name.trim()">Saqlash</BaseButton>
         </template>
      </AdminSheet>
      <AdminConfirm v-model="confirm" />
   </AdminPage>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from "vue";
import AdminConfirm, { type ConfirmState } from "@admin/components/AdminConfirm.vue";
import AdminOptions from "@admin/components/AdminOptions.vue";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminSheet from "@admin/components/AdminSheet.vue";
import AdminSkeleton from "@admin/components/AdminSkeleton.vue";
import AdminRepo from "@admin/entities/AdminRepo";
import { errorMessage } from "@admin/modules/errors";
import { joinParts } from "@admin/modules/format";
import BaseButton from "@shared/ui/BaseButton.vue";

type Position = "left" | "right";
type ReferenceItem = { id: number; name: string; type?: string; position?: Position } & Partial<
   Record<"name_ru" | "name_en" | "type_ru" | "type_en", string | null>
>;

const props = defineProps<{ kind: "districts" | "price-types" }>();
const isCity = computed(() => props.kind === "districts");

const FORM_ID = "reference-form";
const POSITIONS: { value: Position; label: string }[] = [
   { value: "right", label: "Narxdan keyin: 100 so'm" },
   { value: "left", label: "Narxdan oldin: $ 100" },
];

const items = ref<ReferenceItem[]>([]);
const loading = ref(true);
const saving = ref(false);
const editing = ref<ReferenceItem | null>(null);
const formOpen = ref(false);
const error = ref("");
const formError = ref("");
const confirm = ref<ConfirmState | null>(null);
const form = reactive({ name: "", type: "", position: "right" as Position, ru: "", en: "" });

// Tarjima qilinadigan maydon: shaharda — nomi, narx turida — yozuvi ("so'm" → "сум")
const translated = computed(() => (isCity.value ? "name" : "type"));

function details(item: ReferenceItem) {
   const translations = joinParts(item[`${translated.value}_ru`], item[`${translated.value}_en`]) || "tarjimasi yo'q";
   return isCity.value ? translations : joinParts(item.type, translations);
}

async function load() {
   loading.value = true;
   error.value = "";
   try {
      const { data } = await AdminRepo.reference(props.kind);
      items.value = data.filter((item: ReferenceItem) => item.id !== 0);
   } catch (exception) {
      console.error("Ro'yxat yuklanmadi.", exception);
      error.value = "Ro'yxatni yuklab bo'lmadi.";
   } finally {
      loading.value = false;
   }
}

function openForm(item: ReferenceItem | null) {
   editing.value = item;
   form.name = item?.name ?? "";
   form.type = item?.type ?? "";
   form.position = item?.position ?? "right";
   form.ru = item?.[`${translated.value}_ru`] ?? "";
   form.en = item?.[`${translated.value}_en`] ?? "";
   formError.value = "";
   formOpen.value = true;
}

async function save() {
   saving.value = true;
   formError.value = "";
   const payload = {
      name: form.name.trim(),
      ...(isCity.value ? {} : { type: form.type.trim(), position: form.position }),
      [`${translated.value}_ru`]: form.ru.trim(),
      [`${translated.value}_en`]: form.en.trim(),
   };
   try {
      if (editing.value) await AdminRepo.updateReference(props.kind, editing.value.id, payload);
      else await AdminRepo.storeReference(props.kind, payload);
      formOpen.value = false;
      await load();
   } catch (exception) {
      console.error("Saqlab bo'lmadi.", exception);
      formError.value = errorMessage(exception, "Saqlab bo'lmadi.");
   } finally {
      saving.value = false;
   }
}

function askDelete(item: ReferenceItem) {
   formOpen.value = false;
   confirm.value = {
      title: isCity.value ? "Shaharni o'chirish" : "Narx turini o'chirish",
      description: item.name,
      note: "Ortga qaytarib bo'lmaydi. Unga bog'langan e'lonlar bo'lishi mumkin.",
      confirmText: "O'chirish",
      danger: true,
      run: () => remove(item.id),
   };
}

async function remove(id: number) {
   error.value = "";
   try {
      await AdminRepo.deleteReference(props.kind, id);
      await load();
   } catch (exception) {
      console.error("O'chirib bo'lmadi.", exception);
      error.value = errorMessage(exception, "O'chirib bo'lmadi.");
   }
}

onMounted(load);
watch(
   () => props.kind,
   () => {
      formOpen.value = false;
      items.value = [];
      load();
   },
);
</script>
