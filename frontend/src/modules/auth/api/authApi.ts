import { http } from "../../../services/http";

export interface LoginCredentials {
  email: string;
  password: string;
}

export interface AuthUser {
  id: number;
  name: string;
  email: string;
  role: string;
  status: string;
  created_at: string;

  avatar_url?: string | null;
  bio?: string | null;
  academic_information?: {
    academic_year: string | null;
    year_level: string | null;
    semester: string | null;
    major: string | null;
  } | null;
}

export interface LoginResponse {
  message: string;
  user: AuthUser;
  token: string;
  token_type: string;
}

export interface MeResponse {
  data: AuthUser;
}

/**
 * Appended to the login redirect so the next page can tell the user why
 * every stored credential was dropped. Only the inactivity timeout needs it.
 */
export const SESSION_INACTIVE_REASON = "inactivity";

export const authApi = {
  async login(credentials: LoginCredentials): Promise<LoginResponse> {
    const response = await http.post<LoginResponse>("/auth/login", credentials);

    return response.data;
  },

  async me(): Promise<AuthUser> {
    const response = await http.get<MeResponse>("/auth/me");

    return response.data.data;
  },

  /**
   * Extends the 5-hour inactivity window for the current login token.
   * Called only by the user-activity tracker, never by polling or retries.
   */
  async activity(): Promise<void> {
    await http.post("/auth/activity");
  },

  async logout(): Promise<void> {
    await http.post("/auth/logout");
  },
};
