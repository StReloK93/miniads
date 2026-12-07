import { Component } from "vue";
import { IAiDraft, ICategory, InputConfig, IProduct, IProductPayload } from "@shared/types";
import { Inputs } from "@shared/ui/inputs";
import { productInputs, ZodTypeMapping } from "@shared/entities/Product/ProductInputs";
import { useCity } from "@shared/entities/District/useCity";
import { useAuth } from "@shared/store/useAuth";
import { isYearParameter } from "@shared/modules/productSpecs";
import { useCategory } from "@shared/entities/Category/useCategory";
import { t } from "@shared/i18n";
import z from "zod";

/** Asosiy bo'lim ikonkasi (House, Car...) — sarlavha namunasi shundan tanlanadi */
function rootIconOf(category: ICategory): string | null {
   const roots = (useCategory().parentCategories ?? []) as ICategory[];
   return roots.find((root) => root.id === (category.root_id ?? category.id))?.image ?? null;
}

/**
 * E'lon yaratish va tahrirlash formasi uchun umumiy mantiq.
 * Farqi bitta: tahrirlashda `product` beriladi va maydonlar uning qiymatlari bilan to'ldiriladi.
 */
export async function buildProductFormInputs(
   category: ICategory,
   options: { districtId: number | null; product?: IProduct; draft?: IAiDraft | null; draftImages?: File[] },
): Promise<InputConfig[]> {
   const authStore = useAuth();
   const cityStore = useCity();
   const { product } = options;

   if (!cityStore.cities?.length) {
      await cityStore.getCities();
   }

   const baseInputs = productInputs({
      withPrice: category.with_price !== false,
      withImage: category.with_image !== false,
      withTitle: category.with_title !== false,
      hasTelegramUsername: Boolean(authStore.user?.username),
      telegramUsername: authStore.user?.username,
      districts: cityStore.cities || undefined,
      defaultDistrictId: options.districtId,
      rootIcon: rootIconOf(category),
   });

   await Promise.all(baseInputs.map((input) => input.generateProps?.()));

   // Rasmlar ixcham qatorda (76px kvadratlar + "Qo'shish")
   const imagesField = baseInputs.find((input) => input.name === "images");
   if (imagesField) imagesField.props = { ...imagesField.props, variant: "strip" };

   const parameters = category.parameters || [];
   const phoneInput = baseInputs.find((input) => input.name === "phone");
   if (phoneInput) {
      phoneInput.class = parameters.length ? ["mb-3"] : [];
      // Yangi e'lon: profildagi asosiy raqam (birinchi e'londa avtomatik saqlanadi, profilda o'zgartiriladi)
      if (!product && authStore.user?.phone) {
         phoneInput.value = authStore.user.phone;
      }
   }

   const parameterInputs: InputConfig[] = parameters.map((parameter, index) => {
      // Admin "majburiy" deb belgilagan parametr (masalan Naqd-Plastik: yo'nalish va summa)
      const required = Boolean(parameter.pivot?.is_required);
      return {
         component: Inputs[parameter.component] as Component,
         name: `parameter_${parameter.id}`,
         class: index === parameters.length - 1 ? [] : ["mb-3"],
         required,
         optional: !required,
         value: product
            ? product.parameter_values?.find((p) => p.parameter_id === parameter.id)?.value || ""
            : undefined,
         props: {
            title: parameter.title,
            placeholder: parameter.placeholder,
            // Ko'rinishi foydalanuvchi tilida, qiymati asl (o'zbekcha) — filtrlar shunga tayanadi
            options: (parameter.options || []).map((option, i) => ({
               value: option,
               label: parameter.option_labels?.[i] ?? option,
            })),
            inputmode: parameter.type === "number" ? "numeric" : undefined,
            // Yil "2 022" bo'lib ko'rinmasin; kelajak yilini ham yozib bo'lmaydi
            ...(isYearParameter(parameter) ? { grouping: false, max: new Date().getFullYear() + 1 } : {}),
         },
         schema: ZodTypeMapping[parameter.type](required),
      };
   });

   // Telegram assistent e'loni: aloqa — "@nick" (raqam emas). Admin tahrirlaganda telefon maskasi uni o'chirib yubormasin
   if (product?.phone?.startsWith("@") && phoneInput) {
      phoneInput.component = Inputs["FieldText"];
      phoneInput.props = { title: t("form.contact"), placeholder: "@username" };
      phoneInput.schema = z.string({ message: t("form.phoneRequired") }).trim().min(2, t("form.phoneRequired"));
   }

   if (product) {
      baseInputs.forEach((input) => {
         let value = product[input.name as keyof IProduct];
         // Eski e'lonlarda raqam "998934443344" bo'lib saqlangan: 9 xonali maska uni "99-893-44-43" qilib
         // buzardi — 998 ni olib tashlaymiz
         if (input.name === "phone" && typeof value === "string" && !value.startsWith("@")) {
            const digits = value.replace(/\D/g, "");
            if (digits.length === 12 && digits.startsWith("998")) value = digits.slice(3);
         }
         if (value !== undefined) {
            input.value = value;
         }
      });
   }

   // "Matn bilan e'lon": AI matndan topgan qiymatlar (topilmagani — odatdagi boshlang'ich qiymat qoladi)
   const draft = options.draft;
   if (!product && draft) {
      const values: Record<string, unknown> = {
         title: draft.title,
         description: draft.description,
         price: draft.price,
         price_type_id: draft.price_type_id,
         phone: draft.phone,
         district_id: draft.district_id,
      };
      baseInputs.forEach((input) => {
         const value = values[input.name];
         if (value !== null && value !== undefined && value !== "") input.value = value;
      });
      // Matn oynasida tanlangan rasmlar — rasm maydoniga (FieldImage File'ni o'zi ko'rsatadi)
      const imagesInput = baseInputs.find((input) => input.name === "images");
      if (imagesInput && options.draftImages?.length) {
         imagesInput.value = options.draftImages.map((file) => ({ id: null, file, crop_x: 50, crop_y: 50, crop_scale: 1 }));
      }
      // Parametrlar faqat AI tanlagan bo'limda mos keladi (foydalanuvchi boshqa bo'lim tanlasa — tashlanadi)
      if (draft.category_id === category.id) {
         parameterInputs.forEach((input) => {
            const value = draft.parameters[input.name.replace("parameter_", "")];
            if (value !== null && value !== undefined && value !== "") input.value = value;
         });
      }
   }

   return [...baseInputs, ...parameterInputs];
}

/**
 * Forma qiymatlarini API kutayotgan ko'rinishga keltiradi.
 */
export function buildProductPayload(
   values: Record<string, any>,
   options: { categoryId: number | string | undefined; fallbackDistrictId: number | null },
): IProductPayload {
   const districtId = values.district_id !== undefined ? values.district_id : options.fallbackDistrictId;

   const parameters = Object.keys(values)
      .filter((key) => key.startsWith("parameter_"))
      .map((key) => ({ id: key.replace("parameter_", ""), value: values[key] }))
      .filter(({ value }) => value !== null && value !== undefined && value !== "");

   return {
      title: values.title,
      // "telegram" — foydalanuvchi telefon o'rniga Telegram username'ini tanlagan
      phone: values.phone === "telegram" || !values.phone ? "" : values.phone,
      back_color_id: values.back_color_id,
      description: values.description,
      // Bo'sh yoki 0 narx — "Kelishiladi". null emas, "" yuboramiz: FormData null maydonni tashlab yuboradi
      // va tahrirlashda eski narx qolib ketadi
      price: values.price ? values.price : "",
      price_type_id: values.price_type_id,
      category_id: options.categoryId,
      parameters,
      district_id: districtId ? Number(districtId) : null,
      images: values.images,
   };
}
