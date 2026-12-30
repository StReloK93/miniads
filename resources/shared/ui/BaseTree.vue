<template>
   <div @dragover.prevent @drop.prevent="dropAtRoot($event)">
      <p v-if="nodes.length === 0" class="py-6 text-sm text-(--z-muted-text)">Kategoriya hali qo'shilmagan.</p>
      <BaseTreeNode
         v-for="node in nodes"
         :key="String(node.key)"
         :node="node"
         :depth="0"
         @open="emit('open', $event)"
         @move="emit('move', $event)"
      />
   </div>
</template>

<script setup lang="ts">
import BaseTreeNode from "@shared/ui/BaseTreeNode.vue";

export type TreeNodeData = {
   key: string | number;
   label: string;
   children?: TreeNodeData[];
   is_page?: boolean;
   listing_duration_days?: number;
   is_permanent?: boolean;
   is_featured?: boolean;
   image?: string;
};

defineProps<{ nodes: TreeNodeData[] }>();

const emit = defineEmits<{
   /** Shu tugun bilan ishlash (amallar oynasi) */
   (event: "open", node: TreeNodeData): void;
   (event: "move", payload: { node: TreeNodeData; parent: TreeNodeData | null }): void;
}>();

function dropAtRoot(event: DragEvent) {
   const payload = event.dataTransfer?.getData("application/x-miniads-category");
   if (payload) {
      emit("move", { node: JSON.parse(payload) as TreeNodeData, parent: null });
   }
}
</script>
