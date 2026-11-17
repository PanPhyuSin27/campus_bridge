import { http } from "../../../services/http";

import type {
  MarketplaceListing,
  MarketplaceListingsResponse,
} from "../types/marketplace";

export const marketplaceApi = {
  // Get all marketplace listings
  async getListings(): Promise<MarketplaceListingsResponse> {
    const response = await http.get<MarketplaceListingsResponse>(
      "/marketplace/listings",
    );

    return response.data;
  },

  // Get one listing by ID
  async getListingById(id: number): Promise<MarketplaceListing> {
    const response = await http.get<{ data: MarketplaceListing }>(
      `/marketplace/listings/${id}`,
    );

    return response.data.data;
  },
};
