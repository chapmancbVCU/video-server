import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { act, fireEvent, render, screen } from "@testing-library/react";

const { apiGet, apiPost } = vi.hoisted(() => ({ apiGet: vi.fn(), apiPost: vi.fn() }));
vi.mock("@chappy/utils", () => ({
    apiGet,
    apiPost,
    documentTitle: () => {},
    getCsrf: () => "token",
    route: (path) => `/${path.replace(".", "/")}`,
}));
vi.mock("@/components/HlsPlayer", () => ({ default: ({ src }) => <div data-testid="player">{src}</div> }));

import Index from "@/pages/stream/Index";

const wait = (ms) => act(() => vi.advanceTimersByTimeAsync(ms));
const show = (hasKey = false) => render(<Index hasKey={hasKey} server="rtmp://example.test/live" stream={null} />);

describe("Go live", () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
        apiGet.mockReset();
        apiPost.mockReset();
    });

    it("shows the preview while the user is live", async () => {
        apiGet.mockResolvedValueOnce({ stream: { id: 1, url: "/live/a/index.m3u8" } });
        apiGet.mockResolvedValueOnce({ stream: { id: 1, url: "/live/b/index.m3u8" } });
        apiGet.mockResolvedValueOnce({ stream: null });
        show();
        expect(screen.getByRole("status").textContent).toBe("Offline");
        await wait(5000);
        expect(screen.getByRole("status").textContent).toBe("Live");
        expect(screen.getByTestId("player").textContent).toBe("/live/a/index.m3u8");
        // A new link for the same stream must not restart the preview.
        await wait(5000);
        expect(screen.getByTestId("player").textContent).toBe("/live/a/index.m3u8");
        await wait(5000);
        expect(screen.queryByTestId("player")).toBeNull();
    });

    it("explains why the user can't stream", () => {
        render(<Index hasKey maxHours={4} problem="You do not have enough storage." server="rtmp://example.test/live" />);
        expect(screen.getByText("You do not have enough storage.")).toBeTruthy();
    });

    it("creates the first key without asking", async () => {
        const confirm = vi.spyOn(window, "confirm");
        apiPost.mockResolvedValueOnce({ key: "live_abc" });
        show();
        fireEvent.click(screen.getByText("Create a key"));
        await wait(0);
        expect(confirm).not.toHaveBeenCalled();
        expect(screen.getByLabelText("Stream key").value).toBe("live_abc");
        expect(screen.getByText(/won't be shown again/)).toBeTruthy();
    });

    it("asks before replacing a key", () => {
        vi.spyOn(window, "confirm").mockReturnValue(false);
        show(true);
        fireEvent.click(screen.getByText("Create a new key"));
        expect(apiPost).not.toHaveBeenCalled();
    });
});
