<template>
   <form class="flex min-h-full flex-col gap-2" @submit.prevent="submit">
      <p v-if="error" class="adm-alert" role="alert">{{ error }}</p>
      <AdminSkeleton v-if="isLoadingData" />
      <template v-else>
         <p v-if="!formData.length" class="adm-empty">Avval Sozlama ichida parametr yarating.</p>
         <ul class="adm-list">
            <li v-for="item in formData" :key="item.parameter_id" class="py-1">
               <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm">
                  <input v-model="item.select" type="checkbox" class="size-4.5 accent-(--z-primary)" />
                  {{ item.parameter.title || item.parameter.placeholder }}
               </label>
               <!-- Tanlangandagina ma'noga ega savollar -->
               <div v-if="item.select" class="flex items-center gap-6 pb-2 pl-7.5 text-sm text-(--z-muted-text)">
                  <label class="flex min-h-9 cursor-pointer items-center gap-2">
                     <input v-model="item.is_required" type="checkbox" class="size-4 accent-(--z-primary)" />Majburiy
                  </label>
                  <label class="flex items-center gap-2">
                     Tartibi
                     <input v-model.number="item.sort_order" type="number" min="0" max="20" class="adm-input h-9! min-h-0! w-18! py-0!" />
                  </label>
               </div>
            </li>
         </ul>
      </template>
      <footer class="adm-form-foot">
         <BaseButton severity="secondary" :disabled="isLoading" @click="emit('close')">Bekor qilish</BaseButton>
         <BaseButton type="submit" :loading="isLoading" :disabled="isLoadingData || !formData.length">Saqlash</BaseButton>
      </footer>
   </form>
</template>

<script setup lang="ts">
import { onMounted, ref } from "vue";
import AdminSkeleton from "@admin/components/AdminSkeleton.vue";
import BaseButton from "@shared/ui/BaseButton.vue";
import CategoryParameterRepo from "@shared/entities/CategoryParameter/CategoryParameterRepo";
import ParameterRepo from "@shared/entities/Parameter/ParameterRepo";
import { IParameter } from "@shared/types";

const emit = defineEmits<{ (event: "close"): void }>();
const props = defineProps<{ category: { key: number | string; label: string } }>();
const isLoading = ref(false);
const isLoadingData = ref(false);
const error = ref("");
const formData = ref<
   {
      parameter: IParameter;
      parameter_id: number;
      is_required: boolean;
      sort_order: number;
      select: boolean;
   }[]
>([]);

async function submit() {
   isLoading.value = true;
   error.value = "";
   try {
      const submitData = formData.value
         .filter((value) => value.select)
         .map((value) => ({
            parameter_id: value.parameter_id,
            is_required: value.is_required,
            sort_order: value.sort_order,
         }));
      await CategoryParameterRepo.store(props.category.key, submitData);
      emit("close");
   } catch (exception) {
      console.error("Kategoriya parametrlari saqlanmadi.", exception);
      error.value = "Parametrlarni saqlab bo'lmadi. Qayta urinib ko'ring.";
   } finally {
      isLoading.value = false;
   }
}

onMounted(async () => {
   isLoadingData.value = true;
   error.value = "";
   try {
      const [{ data: parameters }, { data: categoryParameters }] = await Promise.all([
         ParameterRepo.index(),
         CategoryParameterRepo.index(props.category.key),
      ]);
      formData.value = parameters.map((parameter: IParameter) => {
         const current = categoryParameters.find((item: IParameter) => item.id === parameter.id);
         return {
            parameter,
            parameter_id: parameter.id,
            is_required: Boolean(current?.pivot?.is_required),
            sort_order: current?.pivot?.sort_order ?? 0,
            select: Boolean(current),
         };
      });
   } catch (exception) {
      console.error("Kategoriya parametrlari yuklanmadi.", exception);
      error.value = "Parametrlarni yuklab bo'lmadi. Qayta urinib ko'ring.";
   } finally {
      isLoadingData.value = false;
   }
});
</script>
