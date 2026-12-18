import { http } from "@/services/http";
import type {
  CampusLocation,
  MentorPost,
  MentorPostFilters,
  MentorPostPayload,
  MentorProfile,
  MentorProfilePayload,
  PublishedMentorPost,
  PublishedMentorPostsParams,
  PublishedMentorPostsResponse,
} from "../interfaces/mentor.interface";

interface ResourceResponse<T> {
  data: T;
}

interface CollectionResponse<T> {
  data: T[];
}

export async function fetchMentorProfile(signal?: AbortSignal): Promise<MentorProfile> {
  const response = await http.get<ResourceResponse<MentorProfile>>('/mentor/profile', { signal })
  return response.data.data
}

export async function createMentorProfile(
  payload: MentorProfilePayload,
): Promise<MentorProfile> {
  const response = await http.post<ResourceResponse<MentorProfile>>(
    "/mentor/profile",
    payload,
  );
  return response.data.data;
}

export async function updateMentorProfile(
  payload: MentorProfilePayload,
): Promise<MentorProfile> {
  const response = await http.patch<ResourceResponse<MentorProfile>>(
    "/mentor/profile",
    payload,
  );
  return response.data.data;
}

export async function deactivateMentorProfile(): Promise<MentorProfile> {
  const response = await http.post<ResourceResponse<MentorProfile>>(
    "/mentor/profile/deactivate",
  );
  return response.data.data;
}

export async function reactivateMentorProfile(): Promise<MentorProfile> {
  const response = await http.post<ResourceResponse<MentorProfile>>(
    "/mentor/profile/reactivate",
  );
  return response.data.data;
}

export async function fetchMentorPosts(
  filters: MentorPostFilters = {},
): Promise<MentorPost[]> {
  const response = await http.get<CollectionResponse<MentorPost>>(
    "/mentor/posts",
    {
      params: filters,
    },
  );
  return response.data.data;
}

export async function fetchMentorPost(id: number): Promise<MentorPost> {
  const response = await http.get<ResourceResponse<MentorPost>>(
    `/mentor/posts/${id}`,
  );
  return response.data.data;
}

export async function createMentorPost(
  payload: MentorPostPayload,
): Promise<MentorPost> {
  const response = await http.post<ResourceResponse<MentorPost>>(
    "/mentor/posts",
    payload,
  );
  return response.data.data;
}

export async function updateMentorPost(
  id: number,
  payload: Partial<MentorPostPayload>,
): Promise<MentorPost> {
  const response = await http.patch<ResourceResponse<MentorPost>>(
    `/mentor/posts/${id}`,
    payload,
  );
  return response.data.data;
}

export async function deleteMentorPost(id: number): Promise<void> {
  await http.delete(`/mentor/posts/${id}`);
}

export async function transitionMentorPost(
  id: number,
  action: "publish" | "pause" | "resume" | "archive",
): Promise<MentorPost> {
  const response = await http.post<ResourceResponse<MentorPost>>(
    `/mentor/posts/${id}/${action}`,
  );
  return response.data.data;
}

export async function fetchActiveCampusLocations(): Promise<CampusLocation[]> {
  const response = await http.get<CollectionResponse<CampusLocation>>(
    "/campus/locations/active",
  );
  return response.data.data;
}
export async function fetchPublishedMentorPosts(
  params: PublishedMentorPostsParams = {},
  signal?: AbortSignal,
): Promise<PublishedMentorPostsResponse<PublishedMentorPost>> {
  const response = await http.get<
    PublishedMentorPostsResponse<PublishedMentorPost>
  >("/mentors/published-posts", { params, signal });

  return response.data;
}
