import AdminField from "@shared/ui/AdminField.vue";
import { Inputs } from "@shared/ui/inputs";
import { InputConfig } from "@shared/types";
import z from "zod";

/** Formada va ro'yxatda ko'rinadigan nomlar: komponent nomi admin uchun hech narsani anglatmaydi */
export const COMPONENT_LABELS: Record<keyof typeof Inputs, string> = {
   FieldText: "Matn",
   FieldNumber: "Son",
   FieldSelect: "Tanlov",
   FieldTextarea: "Uzun matn",
   FieldImage: "Rasm",
   FieldMask: "Qolip bo'yicha",
   FieldColors: "Rang",
   FieldPhone: "Telefon raqami",
   FieldTimeRange: "Ish vaqti",
};
const TYPE_LABELS = { string: "Matn", number: "Son", boolean: "Ha yoki yo'q", array: "Bir nechta qiymat" };
const toOptions = (labels: Record<string, string>) => Object.entries(labels).map(([value, label]) => ({ value, label }));

export const parameterInputs: InputConfig[] = [
   {
      component: AdminField,
      name: "title",
      placeholder: "Nomi",
      props: { adminKind: "text" },
      schema: z.string({ message: "Majburiy maydon!" }).trim().min(1, "Majburiy maydon!"),
      class: ["mb-4"],
   },
   {
      component: AdminField,
      name: "placeholder",
      placeholder: "Bo'sh maydondagi yozuv",
      hint: "Masalan: Tanlang yoki 3",
      props: { adminKind: "text" },
      schema: z.string({ message: "Majburiy maydon!" }).trim().min(1, "Majburiy maydon!"),
      class: ["mb-4"],
   },
   {
      component: AdminField,
      name: "unit",
      placeholder: "O'lchov birligi",
      hint: "Qiymat yonida turadi: m², km. Kerak bo'lmasa, bo'sh qoldiring",
      props: { adminKind: "text" },
      schema: z.string({ message: "Majburiy maydon!" }).optional().nullable(),
      class: ["mb-4"],
   },
   {
      component: AdminField,
      name: "component",
      placeholder: "Qanday to'ldiriladi",
      props: { adminKind: "select", options: toOptions(COMPONENT_LABELS) },
      schema: z.string({ message: "Majburiy maydon!" }),
      class: ["mb-4"],
   },
   {
      component: AdminField,
      name: "type",
      placeholder: "Qanday saqlanadi",
      props: { adminKind: "select", options: toOptions(TYPE_LABELS) },
      schema: z.string({ message: "Majburiy maydon!" }),
      class: ["mb-4"],
   },
   {
      component: AdminField,
      name: "options",
      placeholder: "Variantlar",
      hint: "Vergul bilan ajrating",
      props: { adminKind: "tags" },
      schema: z.array(z.string()).optional().nullable(),
      class: ["mb-4"],
   },
   ...translationInputs(),
];

/**
 * Tarjimalar (ru, en): bo'sh qolsa ilovada o'zbekchasi ko'rinadi.
 * Variantlar tarjimasi asl ro'yxat bilan bir xil tartibda va sonda yoziladi.
 */
function translationInputs(): InputConfig[] {
   const fields = [
      { name: "title", label: "Nomi", kind: "text" },
      { name: "placeholder", label: "Bo'sh maydondagi yozuv", kind: "text" },
      { name: "unit", label: "O'lchov birligi", kind: "text" },
      { name: "options", label: "Variantlar", kind: "tags" },
   ];

   return Object.entries({ ru: "ruscha", en: "inglizcha" }).flatMap(([locale, language]) =>
      fields.map((field) => ({
         component: AdminField,
         name: `${field.name}_${locale}`,
         placeholder: `${field.label}, ${language}`,
         props: { adminKind: field.kind },
         schema: field.kind === "tags" ? z.array(z.string()).optional().nullable() : z.string().trim().optional().nullable(),
         class: ["mb-4"],
      })),
   );
}

export const superRefine = (data: Record<string, unknown>, ctx: z.RefinementCtx) => {
   const isSelect = data.component === "FieldSelect";
   const options = Array.isArray(data.options) ? data.options : [];
   if (isSelect && options.length === 0) {
      ctx.addIssue({
         code: z.ZodIssueCode.custom,
         message: "Tanlov uchun kamida bitta variant yozing.",
         path: ["options"],
      });
   }
};
