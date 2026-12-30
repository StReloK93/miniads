<template>
   <div>
      <div
         class="group relative flex min-h-12 items-center gap-1 border-b border-(--z-border) pl-[calc(var(--depth)*20px)]"
         :class="{ 'bg-(--z-muted)': isDropTarget }"
         :style="{ '--depth': depth }"
         @dragover.prevent="isDropTarget = !node.is_page"
         @dragleave="isDropTarget = false"
         @drop.stop.prevent="dropOnNode"
      >
         <!-- Bo'lim bosilsa — ochiladi/yopiladi, oxirgi kategoriya bosilsa — amallari -->
         <button
            type="button"
            class="flex min-h-12 min-w-0 flex-1 cursor-pointer items-center gap-2 text-left text-sm"
            :aria-expanded="hasChildren ? expanded : undefined"
            @click="hasChildren ? (expanded = !expanded) : emit('open', node)"
         >
            <ChevronRight
               class="size-4 shrink-0 text-(--z-muted-text) transition-transform duration-150"
               :class="{ 'rotate-90': expanded, invisible: !hasChildren }"
               aria-hidden="true"
            />
            <span class="min-w-0 truncate" :class="{ 'font-medium': !node.is_page }">{{ node.label }}</span>
            <span class="shrink-0 text-[13px] text-(--z-muted-text)">{{ note }}</span>
         </button>

         <!-- Kompyuterda: ushlab boshqa bo'limga surish -->
         <span
            class="hidden size-9 shrink-0 cursor-grab place-items-center text-(--z-muted-text) opacity-0 transition-opacity group-hover:opacity-100 sm:grid"
            draggable="true"
            title="Boshqa bo'limga surish"
            @dragstart="onDragStart"
         >
            <GripVertical class="size-4" />
         </span>
         <button
            type="button"
            class="grid size-11 shrink-0 cursor-pointer place-items-center rounded-xl text-(--z-muted-text) transition-colors hover:bg-(--z-muted) hover:text-(--z-foreground)"
            :aria-label="`${node.label}: amallar`"
            @click="emit('open', node)"
         >
            <Ellipsis class="size-5" />
         </button>
      </div>

      <template v-if="expanded">
         <BaseTreeNode
            v-for="child in node.children"
            :key="String(child.key)"
            :node="child"
            :depth="depth + 1"
            @open="emit('open', $event)"
            @move="emit('move', $event)"
         />
      </template>
   </div>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import { ChevronRight, Ellipsis, GripVertical } from "lucide-vue-next";
import type { TreeNodeData } from "@shared/ui/BaseTree.vue";

defineOptions({ name: "BaseTreeNode" });

const props = defineProps<{ node: TreeNodeData; depth: number }>();

const emit = defineEmits<{
   (event: "open", node: TreeNodeData): void;
   (event: "move", payload: { node: TreeNodeData; parent: TreeNodeData | null }): void;
}>();

const expanded = ref(false);
const isDropTarget = ref(false);
const hasChildren = computed(() => Boolean(props.node.children?.length));

/** Nom yonidagi xira izoh: ichida nechta, e'lon necha kun turadi, tezkor bo'limda bormi */
const note = computed(() => {
   const { is_page, is_permanent, listing_duration_days, is_featured, children } = props.node;
   const size = is_page ? (is_permanent ? "muddatsiz" : listing_duration_days ? `${listing_duration_days} kun` : "") : children?.length;
   return [size, is_featured ? "tezkor" : ""].filter(Boolean).join(", ");
});

function onDragStart(event: DragEvent) {
   event.dataTransfer?.setData("application/x-miniads-category", JSON.stringify(props.node));
   if (event.dataTransfer) event.dataTransfer.effectAllowed = "move";
}

function dropOnNode(event: DragEvent) {
   isDropTarget.value = false;
   const payload = event.dataTransfer?.getData("application/x-miniads-category");
   if (!payload || props.node.is_page) return;

   const draggedNode = JSON.parse(payload) as TreeNodeData;
   if (draggedNode.key !== props.node.key) {
      emit("move", { node: draggedNode, parent: props.node });
   }
}
</script>
