/**
 * Qidiruvga e'lon matnini yozganini aniqlash ("Nexia 2 sotiladi 93 123 45 67", "e'lon berish").
 * Ko'p odam e'lon joylashni qidiruv deb o'ylab, matnni shu yerga yozadi — ularga "E'lon joylash" taklif qilinadi.
 * Server ham xuddi shu qoidalar bilan admin uchun ajratadi: app/Support/AdIntent.php.
 */

const WORDS =
   /(^|\s)(sotiladi|sotilyapti|sotilyapdi|sotaman|sotamiz|sotuvga|sotuvda|beriladi|beraman|sotib olaman|olaman|ijaraga (beriladi|beraman|beramiz)|elonn?i? (ber|joyla|qoy|qil|chiqar|tashla)\S*|reklama|obyavlen\S*|razmest\S*|продаю|продается|продаётся|продам|сдаю|сдается|сдаётся|сотилади|сотаман|сотамиз|берилади|эълон (бер|жойла|қўй|қил)\S*|объявлени\S*|размест\S*|реклама)(\s|$)/u;

/** 93 123 45 67, 931234567, +998 93 123-45-67 */
const PHONE = /(^|\D)(998\s?)?\d{2}[\s-]?\d{3}[\s-]?\d{2}[\s-]?\d{2}(\D|$)/u;

/** "narxi 120", "120 ming", "15 mln", "300$" */
const PRICE = /(narxi?\s?\d|цена\s?\d|нархи?\s?\d|\d+\s?(ming|mln|million|dollar|so'?m|sum|usd|минг|млн|сўм|сум|доллар|\$))/u;

export function looksLikeAd(raw: string): boolean {
   const text = raw
      .toLowerCase()
      .replace(/[ʻʼ’‘`´']/g, "")
      .replace(/\s+/g, " ")
      .trim();
   if (text.length < 4) return false;

   // Odatdagi qidiruv 1–3 so'z; 7+ so'z yoki uzun matn — e'lon matni
   if (text.length >= 50 || text.split(" ").length >= 7) return true;

   return WORDS.test(text) || PHONE.test(text) || PRICE.test(text);
}
