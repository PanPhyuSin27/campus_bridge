export function formatMarketplaceCondition(value: string | null | undefined): string {
  return value
    ? value.replaceAll("_", " ").toLowerCase().replace(/\b\w/g, (letter) => letter.toUpperCase())
    : "Not specified";
}
