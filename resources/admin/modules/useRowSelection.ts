import { computed, ref } from "vue";

const LONG_PRESS_MS = 450;
const MOVE_TOLERANCE_PX = 10;

/**
 * Ro'yxatdan bir nechtasini tanlash (Telegramdagidek): "Tanlash" tugmasi yoki qatorni bosib turish rejimni yoqadi.
 * Rejimda bosish qo'shadi/olib tashlaydi; oxirgisi olib tashlansa — rejim tugaydi. Rejimdan tashqarida bosish — `open`.
 */
export function useRowSelection(open: (id: number) => void) {
   const selected = ref<number[]>([]);
   const active = ref(false);

   let timer: ReturnType<typeof setTimeout> | undefined;
   let start: { x: number; y: number } | null = null;
   let longPressed = false;

   function stop() {
      active.value = false;
      selected.value = [];
   }

   function toggle(id: number) {
      if (selected.value.includes(id)) {
         selected.value = selected.value.filter((value) => value !== id);
         if (!selected.value.length) active.value = false;
      } else {
         selected.value = [...selected.value, id];
      }
   }

   function cancelPress() {
      clearTimeout(timer);
      start = null;
   }

   const handlers = (id: number) => ({
      pointerdown: (event: PointerEvent) => {
         if (event.button !== 0) return;
         longPressed = false;
         start = { x: event.clientX, y: event.clientY };
         clearTimeout(timer);
         timer = setTimeout(() => {
            longPressed = true;
            active.value = true;
            if (!selected.value.includes(id)) toggle(id);
            navigator.vibrate?.(12);
         }, LONG_PRESS_MS);
      },
      // Barmoq siljisa (ro'yxatni aylantirish) — tanlanmaydi
      pointermove: (event: PointerEvent) => {
         if (start && Math.hypot(event.clientX - start.x, event.clientY - start.y) > MOVE_TOLERANCE_PX) cancelPress();
      },
      pointerup: cancelPress,
      pointercancel: cancelPress,
      pointerleave: cancelPress,
      click: () => {
         // Bosib turish tugagach keladigan "click" oynani ochmasin
         if (longPressed) {
            longPressed = false;
            return;
         }
         if (active.value) toggle(id);
         else open(id);
      },
      // Telefonda bosib turganda chiqadigan tizim menyusi kerak emas
      contextmenu: (event: Event) => event.preventDefault(),
   });

   return { selected, active, count: computed(() => selected.value.length), start: () => (active.value = true), stop, toggle, handlers };
}
