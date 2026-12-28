import { describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen } from "@testing-library/react";

vi.mock("@chappy/utils", () => ({
    CSRFInput: () => null,
    DisplayErrors: () => null,
    FileSelector: ({ label, inputAttrs }) => <label>{label}<input type="file" {...inputAttrs} /></label>,
    route: (path) => `/${path}`,
    SubmitTag: () => null,
}));

import Upload from "@/pages/video/Upload";

const GIGABYTE = 1024 ** 3;
const choose = (size) => {
    const file = new File(["x"], "a.mp4", { type: "video/mp4" });
    Object.defineProperty(file, "size", { value: size });
    fireEvent.change(screen.getByLabelText("Select a video"), { target: { files: [file] } });
};

describe("Upload", () => {
    it("shows storage and rejects a video that does not fit", () => {
        render(<Upload errors={[]} video={{}} storage={{ used: 19.9 * GIGABYTE, limit: 20 * GIGABYTE }} />);
        expect(screen.getByText("19.9 GB of 20.0 GB used")).toBeTruthy();
        choose(0.2 * GIGABYTE);
        expect(screen.getByRole("alert").textContent).toContain("not have enough storage");
        choose(0.05 * GIGABYTE);
        expect(screen.queryByRole("alert")).toBeNull();
    });
});
