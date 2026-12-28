import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";

const { apiPost } = vi.hoisted(() => ({ apiPost: vi.fn() }));
vi.mock("@chappy/utils", () => ({
    apiPost,
    asset: (path) => `/${path}`,
    documentTitle: () => {},
    getCsrf: () => "token",
    route: (path, params = []) => `/${path.replace(".", "/")}/${params.join("/")}`,
    timeAgo: () => "2 days ago",
}));
vi.mock("@chappy/components/Pagination", () => ({ default: () => null, PaginationSummary: () => null }));

import Index from "@/pages/video/Index";

const video = { id: 7, title: "Chad's demo", length: "01:40", created_at: "", thumbnail: "a.png", status: "complete", isPublic: true };
const show = (videos) => render(<Index videos={videos} pagination={{}} />);

describe("Video list", () => {
    beforeEach(() => vi.spyOn(window, "confirm").mockReturnValue(true));
    afterEach(() => {
        vi.restoreAllMocks();
        apiPost.mockReset();
    });

    it("shows videos with their status", () => {
        show([video, { ...video, id: 8, title: "", thumbnail: null, status: null }]);
        expect(screen.getByText("Chad's demo").getAttribute("href")).toBe("/video/create/7");
        expect(screen.getByText("Ready")).toBeTruthy();
        expect(screen.getByText("Untitled video")).toBeTruthy();
        expect(screen.getByText("Not converted")).toBeTruthy();
        expect(screen.queryByText("Private")).toBeNull();
    });

    it("labels private videos", () => {
        show([{ ...video, isPublic: false }]);
        expect(screen.getByText("Private")).toBeTruthy();
    });

    it("shows a message when there are no videos", () => {
        show([]);
        expect(screen.getByText(/don't have any videos/)).toBeTruthy();
    });

    it("does not delete unless it is confirmed", () => {
        window.confirm.mockReturnValue(false);
        show([video]);
        fireEvent.click(screen.getByLabelText("Delete Chad's demo"));
        expect(apiPost).not.toHaveBeenCalled();
    });

    it("deletes the video that was chosen and shows errors", async () => {
        apiPost.mockRejectedValueOnce(new Error("Video not found."));
        show([video]);
        const button = screen.getByLabelText("Delete Chad's demo");
        fireEvent.click(button);
        expect(button.disabled).toBe(true);
        expect(apiPost).toHaveBeenCalledWith("/video/delete/7", { csrf_token: "token" });
        await waitFor(() => expect(screen.getByRole("alert").textContent).toBe("Video not found."));
        expect(button.disabled).toBe(false);
    });
});
