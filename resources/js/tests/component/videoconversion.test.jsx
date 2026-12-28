import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { act, fireEvent, render, screen } from "@testing-library/react";

const { apiGet, apiPost } = vi.hoisted(() => ({ apiGet: vi.fn(), apiPost: vi.fn() }));
vi.mock("@chappy/utils", () => ({
    apiGet,
    apiPost,
    getCsrf: () => "token",
    route: (path, params) => `/${path.replace(".", "/")}/${params.join("/")}`,
}));
vi.mock("@/components/HlsPlayer", () => ({ default: ({ src }) => <div data-testid="player">{src}</div> }));

import VideoConversion from "@/components/VideoConversion";

const running = { status: "running", progress: 40, stalled: false, url: null };
const complete = { status: "complete", progress: 100, stalled: false, url: "/vod/a/1/b/master.m3u8" };
const wait = (ms) => act(() => vi.advanceTimersByTimeAsync(ms));

describe("VideoConversion", () => {
    beforeEach(() => vi.useFakeTimers());
    afterEach(() => {
        vi.useRealTimers();
        vi.resetAllMocks();
    });

    it("updates progress, stops checking when finished, and plays the video", async () => {
        apiGet.mockResolvedValueOnce({ conversion: { ...running, progress: 70 } });
        apiGet.mockResolvedValueOnce({ conversion: complete });
        render(<VideoConversion videoId={5} initial={running} />);
        expect(screen.getByRole("status").textContent).toContain("40%");

        await wait(3000);
        expect(apiGet.mock.calls[0][0]).toBe("/video/conversion/5");
        expect(screen.getByRole("status").textContent).toContain("70%");

        await wait(3000);
        await wait(30000);
        expect(apiGet).toHaveBeenCalledTimes(2);

        fireEvent.click(screen.getByText("Watch"));
        expect(screen.getByTestId("player").textContent).toBe(complete.url);
    });

    it("cancels and can start again", async () => {
        apiPost.mockResolvedValueOnce({ conversion: { ...running, status: "cancelled" } });
        apiPost.mockResolvedValueOnce({ conversion: { ...running, status: "queued", progress: 0 } });
        render(<VideoConversion videoId={5} initial={running} />);

        fireEvent.click(screen.getByText("Cancel"));
        await wait(0);
        expect(apiPost).toHaveBeenCalledWith("/video/cancel/5", { csrf_token: "token" });
        expect(screen.queryByText("Cancel")).toBeNull();

        fireEvent.click(screen.getByText("Convert"));
        await wait(0);
        expect(apiPost).toHaveBeenLastCalledWith("/video/convert/5", { csrf_token: "token" });
        expect(screen.getByRole("status").textContent).toContain("Waiting");
    });

    it("keeps checking after a network error", async () => {
        apiGet.mockRejectedValueOnce(new Error("offline"));
        apiGet.mockResolvedValueOnce({ conversion: complete });
        render(<VideoConversion videoId={5} initial={running} />);
        await wait(3000);
        expect(screen.getByRole("alert").textContent).toContain("Unable to check progress");
        await wait(3000);
        expect(screen.queryByRole("alert")).toBeNull();
        expect(screen.getByText("Watch")).toBeTruthy();
    });

    it("stops checking when the session ends", async () => {
        apiGet.mockResolvedValue({});
        render(<VideoConversion videoId={5} initial={running} />);
        await wait(12000);
        expect(apiGet).toHaveBeenCalledTimes(1);
        expect(screen.getByRole("alert").textContent).toContain("session ended");
    });

    it("offers to convert a video that has not been converted", () => {
        render(<VideoConversion videoId={5} initial={null} />);
        expect(screen.getByText("Convert")).toBeTruthy();
        expect(apiGet).not.toHaveBeenCalled();
    });
});
