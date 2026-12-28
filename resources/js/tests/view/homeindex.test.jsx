import { describe, expect, it, vi } from "vitest";
import { render, screen } from "@testing-library/react";

vi.mock("@chappy/utils", () => ({
    asset: (path) => `/${path}`,
    documentTitle: () => {},
    route: (path, params = []) => `/${path.replace(".", "/")}/${params.join("/")}`,
    timeAgo: () => "2 days ago",
}));
vi.mock("@chappy/components/Pagination", () => ({ default: () => null }));

import Index from "@/pages/home/Index";

const videos = [{ id: 7, title: "Demo", length: "01:40", created_at: "", thumbnail: "a.png" }];

describe("Home", () => {
    it("shows videos and a login link to visitors", () => {
        render(<Index isLoggedIn={false} videos={videos} pagination={{}} />);
        expect(screen.getByText("Demo").closest("a").getAttribute("href")).toBe("/video/watch/7");
        expect(screen.getByText("Log in")).toBeTruthy();
    });

    it("shows live streams to users who are logged in", () => {
        render(<Index isLoggedIn streams={[{ id: 3, username: "chad" }]} videos={[]} pagination={{}} />);
        expect(screen.getByText("chad").closest("a").getAttribute("href")).toBe("/stream/watch/3");
        expect(screen.queryByText("Log in")).toBeNull();
        expect(screen.getByText("There are no videos yet.")).toBeTruthy();
    });
});
