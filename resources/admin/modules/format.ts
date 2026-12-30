/** 12480 → "12 480" */
export const num = (value?: number | null) => Number(value ?? 0).toLocaleString("ru-RU");

export const percent = (part: number, whole: number) => (whole ? `${Math.round((part / whole) * 100)}%` : "0%");

/** 151103 → "148 KB", 5400000 → "5,1 MB" */
export function fileSize(bytes: number): string {
   const megabytes = bytes / 1024 ** 2;
   if (megabytes < 1) return `${Math.max(1, Math.round(bytes / 1024))} KB`;
   return `${megabytes.toLocaleString("ru-RU", { maximumFractionDigits: 1 })} MB`;
}

type Part = string | number | false | null | undefined;

/** Bo'sh qismlarsiz: "Uy-joy, Navoiy" */
export const joinParts = (...parts: Part[]) => parts.filter(Boolean).join(", ");

/** Oldidagi yozuvga ulanadigan davomi: ", Uy-joy, Navoiy" */
export const joinTail = (...parts: Part[]) => parts.filter(Boolean).map((part) => `, ${part}`).join("");

/** ISO → "14:05" */
export const clock = (iso: string) => new Date(iso).toLocaleTimeString("ru-RU", { hour: "2-digit", minute: "2-digit" });
