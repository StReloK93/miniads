const MAX_SIDE_PX = 1600;

/** Telefon rasmlari va nusxalangan PNG'lar katta — yuborishdan oldin 1600px JPEG'ga kichraytiriladi */
export async function shrinkImage(file: File): Promise<File> {
   try {
      const bitmap = await createImageBitmap(file);
      const scale = Math.min(1, MAX_SIDE_PX / Math.max(bitmap.width, bitmap.height));
      const canvas = document.createElement("canvas");
      canvas.width = Math.round(bitmap.width * scale);
      canvas.height = Math.round(bitmap.height * scale);
      canvas.getContext("2d")!.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
      bitmap.close();
      const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, "image/jpeg", 0.85));
      return blob ? new File([blob], "image.jpg", { type: "image/jpeg" }) : file;
   } catch {
      return file;
   }
}
