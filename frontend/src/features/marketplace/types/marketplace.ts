export interface MarketplaceUser {
  id: number;
  name: string;
}

export interface MarketplaceCategory {
  id: number;
  name: string;
}

export interface MarketplaceImage {
  id: number;
  url: string;
  cloudinary_public_id: string;
  cloudinary_asset_id: string;
  resource_type: string;
  delivery_type: string;
  sort_order: number;
}

export interface MarketplaceListing {
  id: number;
  title: string;
  description: string;
  listing_type: string;
  price: string | null;
  condition: string;
  status: string;

  user: MarketplaceUser;
  category: MarketplaceCategory;
  images: MarketplaceImage[];

  created_at: string;
  updated_at: string;
}

export interface MarketplaceListingsResponse {
  data: MarketplaceListing[];
}
