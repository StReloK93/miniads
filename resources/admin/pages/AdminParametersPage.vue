<template>
   <AdminPage :error="error">
      <template #actions><BaseButton @click="openCreateForm">Qo'shish</BaseButton></template>

      <div class="adm-toolbar">
         <label class="adm-search">
            <Search class="size-4" aria-hidden="true" />
            <input v-model="search" type="search" placeholder="Parametr yoki variant nomi" />
         </label>
         <AdminTabs v-model="kind" :tabs="kindTabs" />
      </div>

      <section class="adm-section">
         <AdminSkeleton v-if="loading && !parameters?.length" />
         <p v-else-if="!visible.length" class="adm-empty">Bunday parametr yo'q.</p>
         <template v-else>
            <header class="adm-list-head"><span>{{ visible.length }} ta parametr</span></header>
            <ul class="adm-list">
               <li v-for="parameter in visible" :key="parameter.id">
                  <button type="button" class="adm-row" @click="openEditForm(parameter)">
                     <span class="adm-row-main">
                        <span class="adm-row-title">{{ parameter.title }}</span>
                        <span class="adm-row-meta">
                           {{ joinParts(kindLabel(parameter), parameter.unit) }}<template v-if="optionsOf(parameter).length">: {{ optionsOf(parameter).join(", ") }}</template>
                        </span>
                     </span>
                  </button>
               </li>
            </ul>
         </template>
      </section>

      <BaseDrawer :open="drawerOpen" :title="title" @close="drawerOpen = false">
         <BaseForm :key="formKey" :submit="submit" :super-refine="superRefine" :input-configs="inputConfigs" @close="drawerOpen = false">
            <template #after>
               <button v-if="editing" type="button" class="adm-link" @click="askDelete(editing)">Parametrni o'chirish</button>
            </template>
         </BaseForm>
      </BaseDrawer>
      <AdminConfirm v-model="confirm" />
   </AdminPage>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, shallowRef } from "vue";
import { Search } from "lucide-vue-next";
import BaseButton from "@shared/ui/BaseButton.vue";
import BaseDrawer from "@shared/ui/BaseDrawer.vue";
import BaseForm from "@admin/components/BaseForm.vue";
import AdminConfirm, { type ConfirmState } from "@admin/components/AdminConfirm.vue";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminSkeleton from "@admin/components/AdminSkeleton.vue";
import AdminTabs from "@admin/components/AdminTabs.vue";
import { joinParts } from "@admin/modules/format";
import ParameterRepo from "@shared/entities/Parameter/ParameterRepo";
import { useFetchDecorator } from "@shared/composables/useFetch";
import { COMPONENT_LABELS, parameterInputs, superRefine } from "@shared/entities/Parameter/ParameterInputs";
import { IParameter } from "@shared/types";

const { data: parameters, execute: executeParameters, isLoading: loading } =
   useFetchDecorator<IParameter[]>(ParameterRepo.index);
const inputConfigs = shallowRef(parameterInputs);

const KINDS: Record<string, string> = COMPONENT_LABELS;
const kindLabel = (parameter: IParameter) => KINDS[parameter.component] ?? parameter.component;
// Serverdan variantlar oddiy satrlar ro'yxati bo'lib keladi
const optionsOf = (parameter: IParameter) => (parameter.options ?? []) as unknown as string[];
const kind = ref("all");
const search = ref("");
const confirm = ref<ConfirmState | null>(null);
// Tahrirlanayotgan parametr (yangi qo'shilayotganda — null)
const editing = ref<IParameter | null>(null);

const kindTabs = computed(() => {
   const list = parameters.value ?? [];
   const kinds = Object.entries(KINDS).map(([value, label]) => ({ value, label }));
   return [{ value: "all", label: "Hammasi" }, ...kinds.filter((tab) => list.some((p) => p.component === tab.value))];
});

const visible = computed(() => {
   const query = search.value.trim().toLowerCase();
   return (parameters.value ?? []).filter(
      (p) =>
         (kind.value === "all" || p.component === kind.value) &&
         (!query || p.title.toLowerCase().includes(query) || optionsOf(p).some((o) => o.toLowerCase().includes(query))),
   );
});

function askDelete(parameter: IParameter) {
   drawerOpen.value = false;
   confirm.value = {
      title: "Parametrni o'chirish",
      description: parameter.title,
      note: "Bu maydon e'lon formasidan olib tashlanadi.",
      confirmText: "O'chirish",
      danger: true,
      run: () => deleteParameter(parameter.id),
   };
}
const drawerOpen = ref(false);
const title = ref("");
const error = ref("");
const formKey = ref(0);
const submit = ref<(values: Record<string, unknown>) => Promise<void>>(async () => {
   throw new Error("Parametr formasi saqlashga tayyor emas.");
});

async function openCreateForm() {
   error.value = "";
   editing.value = null;
   title.value = "Yangi parametr";
   inputConfigs.value.forEach((input) => (input.value = undefined));
   formKey.value += 1;
   submit.value = async (values) => {
      await ParameterRepo.store(values as unknown as IParameter);
      await executeParameters();
   };
   drawerOpen.value = true;
}

async function openEditForm(row: IParameter) {
   const { id } = row;
   error.value = "";
   editing.value = row;
   title.value = row.title;
   try {
      const { data: parameter } = await ParameterRepo.show(id);
      inputConfigs.value.forEach((input) => {
         input.value = parameter ? parameter[input.name] : undefined;
      });
      formKey.value += 1;
      submit.value = async (values) => {
         await ParameterRepo.update(id, values as unknown as IParameter);
         await executeParameters();
      };
      drawerOpen.value = true;
   } catch (exception) {
      console.error("Parametr ma'lumotini yuklab bo'lmadi.", exception);
      error.value = "Parametrni tahrirlash uchun ma'lumotni yuklab bo'lmadi.";
   }
}

async function deleteParameter(id: string | number) {
   try {
      await ParameterRepo.delete(id);
      await executeParameters();
   } catch (exception) {
      console.error("Parametrni o'chirib bo'lmadi.", exception);
      error.value = "Parametrni o'chirib bo'lmadi.";
   }
}

onMounted(async () => {
   try {
      await executeParameters();
   } catch (exception) {
      console.error("Parametrlarni yuklab bo'lmadi.", exception);
      error.value = "Parametrlarni yuklab bo'lmadi. Sahifani yangilab ko'ring.";
   }
});
</script>
