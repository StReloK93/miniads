/** Serverning o'z xabari bo'lsa — o'sha, bo'lmasa berilgan matn */
export function errorMessage(exception: unknown, fallback: string): string {
   const response = (exception as { response?: { data?: { message?: unknown } } } | null)?.response;
   const message = response?.data?.message;
   return typeof message === "string" && message ? message : fallback;
}
