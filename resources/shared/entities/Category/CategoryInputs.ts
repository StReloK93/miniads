import AdminField from "@shared/ui/AdminField.vue";
import { InputConfig } from "@shared/types";
import z from "zod";

export const categoryInputs: InputConfig[] = [
   {
      component: AdminField,
      name: "name",
      placeholder: "Nomi",
      props: { adminKind: "text" },
      schema: z.string({ message: "Majburiy maydon!" }).trim().min(1, "Majburiy maydon!"),
      class: ["mb-4"],
   },
   // Tarjimalar: ilova shu tilda ochilganda ko'rinadi; bo'sh qolsa — o'zbekchasi
   {
      component: AdminField,
      name: "name_ru",
      placeholder: "Ruscha nomi",
      props: { adminKind: "text" },
      schema: z.string().trim().optional().nullable(),
      class: ["mb-4"],
   },
   {
      component: AdminField,
      name: "name_en",
      placeholder: "Inglizcha nomi",
      props: { adminKind: "text" },
      schema: z.string().trim().optional().nullable(),
      class: ["mb-4"],
   },
   {
      component: AdminField,
      name: "is_page",
      placeholder: "E'lon shu bo'limga joylanadi",
      hint: "O'chiq bo'lsa, u faqat ichki bo'limlarni yig'ib turadi",
      props: { adminKind: "toggle" },
      schema: z.boolean().optional(),
      class: ["mb-4"],
   },
   {
      component: AdminField,
      name: "with_price",
      placeholder: "Narx so'raladi",
      props: { adminKind: "toggle" },
      schema: z.boolean().optional(),
      class: ["mb-4"],
   },
   {
      component: AdminField,
      name: "with_image",
      placeholder: "Rasm so'raladi",
      props: { adminKind: "toggle" },
      schema: z.boolean().optional(),
      class: ["mb-4"],
   },
   // O'chirilsa e'lon formasida "Sarlavha" maydoni chiqmaydi — sarlavha parametrlardan yasaladi
   // (masalan Naqd-Plastik: "Naqd → Plastik · 1 000 000 so'm")
   {
      component: AdminField,
      name: "with_title",
      value: true,
      placeholder: "Sarlavha so'raladi",
      hint: "O'chiq bo'lsa, sarlavha parametrlardan yasaladi",
      props: { adminKind: "toggle" },
      schema: z.boolean().optional(),
      class: ["mb-4"],
   },
   {
      component: AdminField,
      name: "listing_duration_days",
      placeholder: "E'lon necha kun turadi",
      props: { adminKind: "number", min: 1, max: 365 },
      schema: z.coerce.number({ message: "Majburiy maydon!" }).min(1, "Davomiyligi 1 dan katta bo'lishi kerak!"),
      class: ["mb-4"],
   },
   // Yoqilsa davomiylik hisobga olinmaydi: e'lonlar o'zi o'chirilmaguncha turadi (masalan Kafe-restoranlar)
   {
      component: AdminField,
      name: "is_permanent",
      placeholder: "E'lonlar muddatsiz turadi",
      hint: "Yoqilsa, yuqoridagi kunlar hisobga olinmaydi",
      props: { adminKind: "toggle" },
      schema: z.boolean().optional(),
      class: ["mb-4"],
   },
   // Bosh sahifadagi "Tezkor bo'limlar" qatori (kategoriyalar tagida)
   {
      component: AdminField,
      name: "is_featured",
      placeholder: "Tezkor bo'limlarda chiqadi",
      hint: "Bosh sahifada, kategoriyalar tagidagi qator",
      props: { adminKind: "toggle" },
      schema: z.boolean().optional(),
      class: ["mb-4"],
   },
   {
      component: AdminField,
      name: "featured_order",
      placeholder: "Tezkor bo'limlardagi o'rni (1, 2, 3)",
      props: { adminKind: "number", min: 0, max: 999 },
      schema: z.coerce.number().min(0).optional().nullable(),
      class: ["mb-4"],
   },
   {
      component: AdminField,
      name: "image",
      placeholder: "Belgisi (SVG fayl)",
      props: { adminKind: "file" },
      schema: z
         .union([
            z.instanceof(File, { message: "Fayl bo'lishi shart" }),
            z.string().min(1, { message: "Yozuv bo'sh bo'lmasligi kerak" }),
         ])
         .optional()
         .nullable(),
      class: ["mb-4"],
   },
];
