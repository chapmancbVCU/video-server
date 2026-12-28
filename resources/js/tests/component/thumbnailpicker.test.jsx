import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen } from "@testing-library/react";

vi.mock("@chappy/utils", () => ({ asset: (path) => `/${path}` }));

import ThumbnailPicker from "@/components/ThumbnailPicker";

const thumbnails = [
    { id: 1, url: "a/1.png", active: 0, custom: 0 },
    { id: 2, url: "a/2.png", active: 1, custom: 0 },
    { id: 3, url: "a/3.png", active: 0, custom: 0 },
];
const image = (type = "image/png", size = 100) => {
    const file = new File(["x"], "photo", { type });
    Object.defineProperty(file, "size", { value: size });
    return file;
};
const choose = (file) => fireEvent.change(screen.getByLabelText("Thumbnail image"), { target: { files: file ? [file] : [] } });

// The form decides what is saved, so this is what is checked.
const submitted = () => new FormData(document.querySelector("form")).get("thumbnail");
const show = (items = thumbnails) => render(<form><ThumbnailPicker thumbnails={items} /></form>);

describe("ThumbnailPicker", () => {
    beforeEach(() => {
        URL.createObjectURL = vi.fn(() => "blob:preview");
        URL.revokeObjectURL = vi.fn();
    });
    afterEach(() => vi.restoreAllMocks());

    it("starts with the active thumbnail", () => {
        show();
        expect(submitted()).toBe("2");
        expect(screen.getByRole("status").textContent).toBe("");
    });

    it("selects a different thumbnail without saving it", () => {
        show();
        fireEvent.click(screen.getByLabelText(/Frame 3/));
        expect(submitted()).toBe("3");
        expect(screen.getByRole("status").textContent).toContain("Not saved yet");
        expect(screen.getByLabelText(/Frame 2 \(current\)/)).toBeTruthy();
    });

    it("previews and selects an image", () => {
        show();
        choose(image());
        expect(submitted()).toBe("upload");
        expect(document.querySelector('img[src="blob:preview"]')).toBeTruthy();
        fireEvent.click(screen.getByLabelText(/Frame 1/));
        expect(submitted()).toBe("1");
    });

    it("rejects files that can't be used", () => {
        show();
        choose(image("application/pdf"));
        expect(screen.getByRole("alert").textContent).toContain("PNG, JPEG, or GIF");
        choose(image("image/png", 6 * 1024 * 1024));
        expect(screen.getByRole("alert").textContent).toContain("5MB");
        expect(submitted()).toBe("2");
    });

    it("returns to the saved thumbnail when the image is removed", () => {
        show();
        choose(image());
        choose(null);
        expect(submitted()).toBe("2");
        expect(URL.revokeObjectURL).toHaveBeenCalledWith("blob:preview");
    });

    it("labels an image that was uploaded earlier", () => {
        show([...thumbnails, { id: 9, url: "a/9.jpg", active: 0, custom: 1 }]);
        expect(screen.getByLabelText(/Your image/)).toBeTruthy();
        expect(screen.getByText("Replace your image")).toBeTruthy();
    });
});
