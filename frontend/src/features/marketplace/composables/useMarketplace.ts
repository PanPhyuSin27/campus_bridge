import { useQuery } from "@tanstack/vue-query";
import { marketplaceApi } from "../api/marketplaceApi";

export function useMarketplaceListings() {
  return useQuery({
    queryKey: ["marketplace", "listings"],
    queryFn: () => marketplaceApi.getListings(),
  });
}

export function useMarketplaceListing(id: number) {
  return useQuery({
    queryKey: ["marketplace", "listing", id],
    queryFn: () => marketplaceApi.getListingById(id),
  });
}
