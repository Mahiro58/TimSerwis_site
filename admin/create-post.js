/* ========================================
   EDYTOR QUILL
   ======================================== */

const postForm = document.getElementById("post-form");
const contentInput = document.getElementById("content");
const contentError = document.getElementById("content-error");

const quill = new Quill("#editor", {

    theme: "snow",

    placeholder: "Wprowadź treść aktualności...",

    modules: {

        toolbar: [

            [{ header: [1, 2, 3, false] }],

            [{ size: ["small", false, "large", "huge"] }],

            ["bold", "italic", "underline", "strike"],

            [{ color: [] }, { background: [] }],

            [{ list: "ordered" }, { list: "bullet" }],

            [{ align: [] }],

            ["blockquote", "link"],

            ["clean"]

        ]

    },

    formats: [
        "header",
        "size",
        "bold",
        "italic",
        "underline",
        "strike",
        "color",
        "background",
        "list",
        "align",
        "blockquote",
        "link"
    ]

});

// Przywrócenie treści po błędzie formularza

if (contentInput.value.trim() !== "") {

    quill.clipboard.dangerouslyPasteHTML(
        contentInput.value
    );

}

// Synchronizacja edytora z formularzem

quill.on("text-change", () => {

    contentInput.value = quill.getSemanticHTML();

    contentError.textContent = "";

});

// Walidacja przed zapisaniem

postForm.addEventListener("submit", event => {

    const text = quill.getText().trim();

    if (text.length === 0) {

        event.preventDefault();

        contentError.textContent =
            "Treść aktualności jest wymagana.";

        quill.focus();

        return;
    }

    contentInput.value = quill.getSemanticHTML();

});


const imageInput = document.getElementById("images");
const imagePreview = document.getElementById("image-preview");
const imageError = document.getElementById("image-error");

const MAX_IMAGES = 10;
const MAX_IMAGE_SIZE = 5 * 1024 * 1024;

const allowedTypes = [
    "image/jpeg",
    "image/png",
    "image/webp"
];

let selectedImages = [];
let previewUrls = [];

function updateFileInput() {

    const transfer = new DataTransfer();

    selectedImages.forEach(file => {
        transfer.items.add(file);
    });

    imageInput.files = transfer.files;
}

function renderImagePreview() {

    previewUrls.forEach(url => {
        URL.revokeObjectURL(url);
    });

    previewUrls = [];

    imagePreview.replaceChildren();

    selectedImages.forEach((file, index) => {

        const card = document.createElement("div");
        card.className = "media-preview-card";

        const image = document.createElement("img");

        const url = URL.createObjectURL(file);

        previewUrls.push(url);

        image.src = url;
        image.alt = file.name;

        const filename = document.createElement("span");
        filename.className = "media-filename";
        filename.textContent = file.name;

        const removeButton = document.createElement("button");

        removeButton.type = "button";
        removeButton.className = "media-remove-button";
        removeButton.textContent = "×";

        removeButton.setAttribute(
            "aria-label",
            `Usuń zdjęcie ${file.name}`
        );

        removeButton.addEventListener("click", () => {

            selectedImages.splice(index, 1);

            updateFileInput();
            renderImagePreview();

            imageError.textContent = "";
        });

        card.appendChild(image);
        card.appendChild(filename);
        card.appendChild(removeButton);

        imagePreview.appendChild(card);
    });
}

imageInput.addEventListener("change", () => {

    imageError.textContent = "";

    const newFiles = Array.from(imageInput.files);

    const errors = [];

    for (const file of newFiles) {

        if (selectedImages.length >= MAX_IMAGES) {

            errors.push(
                "Możesz dodać maksymalnie 10 zdjęć."
            );

            break;
        }

        if (!allowedTypes.includes(file.type)) {

            errors.push(
                `Niedozwolony format: ${file.name}`
            );

            continue;
        }

        if (file.size > MAX_IMAGE_SIZE) {

            errors.push(
                `Zdjęcie przekracza 5 MB: ${file.name}`
            );

            continue;
        }

        const alreadySelected = selectedImages.some(
            selected =>
                selected.name === file.name &&
                selected.size === file.size &&
                selected.lastModified === file.lastModified
        );

        if (!alreadySelected) {
            selectedImages.push(file);
        }
    }

    imageError.textContent = errors.join(" ");

    updateFileInput();
    renderImagePreview();
});