<template>
   <!--
      Pastdan chiqadigan oyna: sarlavha va doim ko'rinadigan ✕. Telegram "orqaga" tugmasi (va brauzerda Esc)
      avval oynani yopadi, sahifani emas. z-200: pastki menyu (z-100) ustida.
   -->
   <Teleport to="body">
      <Transition name="sheet-fade">
         <div v-if="open" class="fixed inset-0 z-200 bg-black/35 app-frame-fixed" aria-hidden="true" @click="close" />
      </Transition>
      <Transition name="sheet-slide">
         <section
            v-if="open"
            ref="panel"
            role="dialog"
            aria-modal="true"
            :aria-label="title"
            tabindex="-1"
            class="fixed inset-x-0 bottom-0 z-201 flex max-h-[85vh] flex-col rounded-t-[20px] bg-(--z-card) text-(--z-foreground) shadow-[0_-12px_32px_-12px_rgb(15_23_42/0.25)] outline-none app-frame-fixed"
            @keydown.esc="close"
         >
            <span class="mx-auto mt-2 h-1 w-9 shrink-0 rounded-full bg-(--z-border)" aria-hidden="true" />
            <header class="flex items-center justify-between gap-3 px-4 pt-2 pb-2">
               <h2 class="text-[16px] font-bold truncate">{{ title }}</h2>
               <button
                  type="button"
                  class="size-10 -mr-1.5 shrink-0 grid place-items-center rounded-full bg-(--z-secondary) cursor-pointer transition-transform duration-150 ease-out active:scale-95"
                  :aria-label="$t('common.close')"
                  @click="close"
               >
                  <X class="size-5" />
               </button>
            </header>
            <div class="min-h-0 grow overflow-y-auto px-4 pb-[calc(var(--safe-area-bottom)+1rem)]">
               <slot />
            </div>
         </section>
      </Transition>
   </Teleport>
</template>

<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { isTMA, postEvent } from "@tma.js/bridge";
import { X } from "lucide-vue-next";
import { pushBackHandler } from "@/modules/navigation";

const props = defineProps<{ open: boolean; title: string }>();
const emit = defineEmits<{ (e: "close"): void }>();

const route = useRoute();
const panel = ref<HTMLElement | null>(null);
let removeBackHandler: (() => void) | null = null;

function close() {
   emit("close");
}

function setTelegramBackButton(visible: boolean) {
   if (isTMA()) postEvent("web_app_setup_back_button", { is_visible: visible });
}

function attach() {
   removeBackHandler = pushBackHandler(close);
   // Bosh sahifada Telegram tugmasi yashirin — oyna ochiqligida ko'rinadi
   setTelegramBackButton(true);
   document.body.classList.add("overflow-hidden");
   nextTick(() => panel.value?.focus());
}

function detach() {
   if (!removeBackHandler) return;
   removeBackHandler();
   removeBackHandler = null;
   setTelegramBackButton(route.name !== "home");
   document.body.classList.remove("overflow-hidden");
}

watch(
   () => props.open,
   (open) => (open ? attach() : detach()),
   { immediate: true },
);

onBeforeUnmount(detach);
</script>

<style scoped>
.sheet-fade-enter-active,
.sheet-fade-leave-active {
   transition: opacity 200ms ease-out;
}
.sheet-fade-enter-from,
.sheet-fade-leave-to {
   opacity: 0;
}

.sheet-slide-enter-active {
   transition: transform 240ms cubic-bezier(0.22, 1, 0.36, 1);
}
.sheet-slide-leave-active {
   transition: transform 180ms ease-in;
}
.sheet-slide-enter-from,
.sheet-slide-leave-to {
   transform: translateY(100%);
}

@media (prefers-reduced-motion: reduce) {
   .sheet-slide-enter-active,
   .sheet-slide-leave-active {
      transition: opacity 150ms ease-out;
   }
   .sheet-slide-enter-from,
   .sheet-slide-leave-to {
      transform: none;
      opacity: 0;
   }
}
</style>
