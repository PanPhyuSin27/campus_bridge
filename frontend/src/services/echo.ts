
import Echo from "laravel-echo";
import Pusher from "pusher-js";
import { getToken } from "../modules/auth/authToken";
import { queryClient } from "./queryClient";
import { marketplaceNotificationKeys } from "../features/marketplace/composables/useMarketplaceNotifications";

declare global {
  interface Window {
    Pusher: typeof Pusher;
    getEchoDebugInfo?: () => {
      connectionState: string;
      channels: {
        name: string;
        subscribed: boolean;
      }[];
    } | null;
  }
}

window.Pusher = Pusher;

const backendUrl = (
  import.meta.env.VITE_BACKEND_URL || "http://127.0.0.1:8000"
).replace(/\/$/, "");

let echoInstance: Echo<"reverb"> | null = null;

export function connectEcho(userId: number): void {
  const token = getToken();

  if (!token) {
    throw new Error("Authentication token is missing.");
  }

  disconnectEcho();

  echoInstance = new Echo({
    broadcaster: "reverb",
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST || "localhost",
    wsPort: Number(import.meta.env.VITE_REVERB_PORT || 8080),
    wssPort: Number(import.meta.env.VITE_REVERB_PORT || 8080),
    forceTLS: (import.meta.env.VITE_REVERB_SCHEME || "http") === "https",
    enabledTransports: ["ws", "wss"],
    authEndpoint: `${backendUrl}/broadcasting/auth`,
    auth: {
      headers: {
        Authorization: `Bearer ${token}`,
        Accept: "application/json",
      },
    },
  });

  const connector = echoInstance.connector;

  console.log("Echo initialized:", echoInstance);
  console.log("Reverb host:", import.meta.env.VITE_REVERB_HOST);
  console.log("Reverb port:", import.meta.env.VITE_REVERB_PORT);

  connector.pusher.connection.bind("state_change", (states: any) => {
    console.log(
      "Reverb connection state:",
      states.previous,
      "→",
      states.current,
    );
  });

  connector.pusher.connection.bind("error", (error: any) => {
    console.error("Reverb connection error:", error);
  });

  const channel = echoInstance.private(`App.Models.User.${userId}`);

  channel.subscribed(() => {
    console.log(
      "Private channel subscription successful:",
      `App.Models.User.${userId}`,
    );
  });

  channel.error((error: unknown) => {
    console.error("Private channel subscription failed:", error);
  });

  channel.notification((notification: unknown) => {
    console.log("Marketplace notification received:", notification);

    void queryClient.invalidateQueries({
      queryKey: marketplaceNotificationKeys.all,
    });
  });
}

export function getEchoDebugInfo() {
  if (!echoInstance) {
    return null;
  }

  return {
    connectionState: echoInstance.connector.pusher.connection.state,
    channels: echoInstance.connector.pusher.allChannels().map((channel) => ({
      name: channel.name,
      subscribed: channel.subscribed,
    })),
  };
}

if (import.meta.env.DEV) {
  window.getEchoDebugInfo = getEchoDebugInfo;
}

export function disconnectEcho(): void {
  if (echoInstance) {
    echoInstance.disconnect();
    echoInstance = null;
  }

  if (import.meta.env.DEV) {
    window.getEchoDebugInfo = getEchoDebugInfo;
  }
}
