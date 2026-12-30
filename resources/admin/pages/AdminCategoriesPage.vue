<template>
   <AdminPage :error="error">
      <template #actions><BaseButton @click="openCreateForm()">Qo'shish</BaseButton></template>

      <AdminSkeleton v-if="loading && !convertTreeNode.length" />
      <BaseTree v-else :nodes="convertTreeNode" @open="menuNode = $event" @move="onNodeDrop" />

      <!-- Bitta kategoriya bilan ishlash -->
      <AdminSheet :open="menuNode !== null" :title="menuNode?.label ?? ''" @close="menuNode = null">
         <ul v-if="menuNode" class="adm-actions">
            <li><button type="button" @click="run(openEditForm)"><Pencil class="size-4.5" />Tahrirlash</button></li>
            <li v-if="menuNode.is_page">
               <button type="button" @click="run((node) => (pageData.selectedCategory = node))"><ListFilter class="size-4.5" />E'lon formasidagi maydonlar</button>
            </li>
            <li v-else>
               <button type="button" @click="run(openCreateForm)"><Plus class="size-4.5" />Ichiga kategoriya qo'shish</button>
            </li>
            <li><button type="button" @click="run(askDelete)"><Trash2 class="size-4.5" />O'chirish</button></li>
         </ul>
      </AdminSheet>

      <BaseDrawer
         :open="pageData.drawerToggle"
         :title="pageData.title"
         :description="pageData.selectedParent ? `${pageData.selectedParent.label} ichida` : ''"
         @close="pageData.drawerToggle = false"
      >
         <BaseForm :key="formKey" :submit="submit" :input-configs="inputConfigs" @close="pageData.drawerToggle = false" />
      </BaseDrawer>

      <BaseDrawer
         :open="pageData.selectedCategory !== null"
         :title="pageData.selectedCategory?.label ?? ''"
         description="E'lon formasida so'raladigan maydonlar"
         @close="pageData.selectedCategory = null"
      >
         <CategoryParameterDialog
            v-if="pageData.selectedCategory"
            :key="String(pageData.selectedCategory.key)"
            :category="pageData.selectedCategory"
            @close="pageData.selectedCategory = null"
         />
      </BaseDrawer>

      <AdminConfirm v-model="confirm" />
   </AdminPage>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref, shallowRef, watch } from "vue";
import { ListFilter, Pencil, Plus, Trash2 } from "lucide-vue-next";
import AdminConfirm, { type ConfirmState } from "@admin/components/AdminConfirm.vue";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminSheet from "@admin/components/AdminSheet.vue";
import AdminSkeleton from "@admin/components/AdminSkeleton.vue";
import BaseButton from "@shared/ui/BaseButton.vue";
import BaseDrawer from "@shared/ui/BaseDrawer.vue";
import BaseTree from "@shared/ui/BaseTree.vue";
import type { TreeNodeData } from "@shared/ui/BaseTree.vue";
import BaseForm from "@admin/components/BaseForm.vue";
import CategoryRepo from "@shared/entities/Category/CategoryRepo";
import CategoryParameterDialog from "@admin/components/CategoryParameterDialog.vue";
import { categoryInputs } from "@shared/entities/Category/CategoryInputs";
import { findParentId, formatCategories } from "@admin/modules/Helpers";
import { useFetchDecorator } from "@shared/composables/useFetch";

const { data: parentCategories, execute: fetchCategories, isLoading: loading } = useFetchDecorator<any[]>(CategoryRepo.parents);
const error = ref("");
const confirm = ref<ConfirmState | null>(null);
// Amallari ochilgan kategoriya
const menuNode = ref<TreeNodeData | null>(null);
/** Avval amallar oynasi yopiladi, keyin tanlangan amal ochiladi */
function run(action: (node: TreeNodeData) => unknown) {
   const node = menuNode.value;
   menuNode.value = null;
   if (node) action(node);
}

const formKey = ref(0);
const convertTreeNode = ref<TreeNodeData[]>([]);
watch(
   () => parentCategories.value,
   () => {
      convertTreeNode.value = formatCategories(parentCategories.value || []);
   },
);

const pageData = reactive<{
   drawerToggle: boolean;
   title: string;
   selectedParent: TreeNodeData | null;
   selectedCategory: TreeNodeData | null;
}>({
   drawerToggle: false,
   title: "",
   selectedParent: null,
   selectedCategory: null,
});

const inputConfigs = shallowRef(categoryInputs);
const submit = ref<(values: Record<string, unknown>) => Promise<void>>(async () => {
   throw new Error("Kategoriya formasi saqlashga tayyor emas.");
});

function resetInputs() {
   inputConfigs.value.forEach((input) => {
      // Yangi kategoriyada sarlavha odatdagidek so'raladi
      input.value = input.name === "with_title" ? true : undefined;
   });
   formKey.value += 1;
}

async function openCreateForm(parent: TreeNodeData | null = null) {
   error.value = "";
   pageData.title = "Yangi kategoriya";
   pageData.selectedParent = parent;
   resetInputs();
   submit.value = async (values) => {
      await CategoryRepo.store(parent?.key ?? null, values as { name: string; image?: File | string });
      await fetchCategories();
   };
   pageData.drawerToggle = true;
}

async function openEditForm(node: TreeNodeData) {
   error.value = "";
   pageData.selectedParent = null;
   pageData.title = node.label;
   try {
      const { data: category } = await CategoryRepo.show(node.key);
      inputConfigs.value.forEach((input) => {
         input.value = category[input.name];
      });
      formKey.value += 1;
      submit.value = async (values) => {
         await CategoryRepo.update(String(node.key), values as { name: string; image?: File | string });
         await fetchCategories();
      };
      pageData.drawerToggle = true;
   } catch (exception) {
      console.error("Kategoriya ma'lumotini yuklab bo'lmadi.", exception);
      error.value = "Kategoriyani tahrirlash uchun ma'lumotni yuklab bo'lmadi.";
   }
}

async function onNodeDrop(payload: { node: TreeNodeData; parent: TreeNodeData | null }) {
   const newParentId = payload.parent?.key ?? null;
   if (payload.node.key === newParentId) return;
   if (payload.parent && containsCategory(payload.node, payload.parent.key)) {
      error.value = "Kategoriyani uning ichki bo'limi ichiga ko'chirib bo'lmaydi.";
      return;
   }

   const currentParent = findParentId(convertTreeNode.value, payload.node.key);
   if (currentParent?.key === newParentId || (!currentParent && newParentId === null)) return;

   error.value = "";
   try {
      await CategoryRepo.changeParent(Number(payload.node.key), newParentId);
      await fetchCategories();
   } catch (exception) {
      console.error("Kategoriya joylashuvini yangilab bo'lmadi.", exception);
      error.value = "Kategoriya joylashuvini o'zgartirib bo'lmadi.";
      await fetchCategories();
   }
}

function containsCategory(node: TreeNodeData, targetKey: string | number): boolean {
   return node.key === targetKey || Boolean(node.children?.some((child) => containsCategory(child, targetKey)));
}

function askDelete(node: TreeNodeData) {
   confirm.value = {
      title: "Kategoriyani o'chirish",
      description: node.label,
      note: "Kategoriya katalogdan olib tashlanadi.",
      confirmText: "O'chirish",
      danger: true,
      run: () => deleteCategory(node.key),
   };
}

async function deleteCategory(id: string | number) {
   try {
      await CategoryRepo.delete(id);
      await fetchCategories();
   } catch (exception) {
      console.error("Kategoriyani o'chirib bo'lmadi.", exception);
      error.value = "Kategoriyani o'chirib bo'lmadi.";
   }
}

onMounted(async () => {
   try {
      await fetchCategories();
   } catch (exception) {
      console.error("Kategoriyalarni yuklab bo'lmadi.", exception);
      error.value = "Kategoriyalarni yuklab bo'lmadi. Sahifani yangilab ko'ring.";
   }
});
</script>
