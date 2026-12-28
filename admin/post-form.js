/* ========================================
   ELEMENTY FORMULARZA
   ======================================== */

const postForm = document.getElementById("post-form");

const contentInput = document.getElementById("content");
const contentError = document.getElementById("content-error");

const imageInput = document.getElementById("images");
const videoInput = document.getElementById("videos");

const youtubeInput = document.getElementById("youtube-input");
const addYoutubeButton = document.getElementById("add-youtube");

const mediaOrderInput = document.getElementById("media-order");
const youtubeUrlsInput = document.getElementById("youtube-urls");

const mediaPreview = document.getElementById("media-preview");
const mediaError = document.getElementById("media-error");
const mediaCount = document.getElementById("media-count");
const mediaEmpty = document.getElementById("media-empty");

const saveButton = document.getElementById("save-post");

const originalButtonText = saveButton.textContent.trim();


/* ========================================
   EDYTOR QUILL
   ======================================== */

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

// Wczytanie istniejącej treści aktualności

if (contentInput.value.trim() !== "") {

    quill.clipboard.dangerouslyPasteHTML(
        contentInput.value
    );

}

quill.on("text-change", () => {

    contentInput.value = quill.getSemanticHTML();

    contentError.textContent = "";

});


/* ========================================
   KONFIGURACJA MULTIMEDIÓW
   ======================================== */

const MEDIA_LIMITS = {

    image: {
        count: 10,
        size: 5 * 1024 * 1024,
        types: [
            "image/jpeg",
            "image/png",
            "image/webp"
        ]
    },

    video: {
        count: 3,
        size: 50 * 1024 * 1024,
        types: [
            "video/mp4",
            "video/webm"
        ]
    },

    youtube: {
        count: 3
    }

};

let selectedMedia = [];


/* ========================================
   FUNKCJE POMOCNICZE
   ======================================== */

function countMedia(type) {

    return selectedMedia.filter(
        media => media.type === type
    ).length;

}

function formatFileSize(bytes) {

    return (bytes / 1024 / 1024).toFixed(2) + " MB";

}

function isLocalMediaPath(path) {

    return typeof path === "string" &&
        /^\/uploads\/posts\/[a-f0-9]{32}\.(jpg|png|webp|mp4|webm)$/.test(path);

}


/* ========================================
   YOUTUBE
   ======================================== */

function extractYouTubeId(value) {

    try {

        const url = new URL(value.trim());

        if (
            !["http:", "https:"].includes(url.protocol) ||
            url.username ||
            url.password ||
            url.port
        ) {
            return null;
        }

        const host = url.hostname.toLowerCase();

        let id = null;

        if (host === "youtu.be") {

            id = url.pathname.replace(/^\/|\/$/g, "");

        } else if ([

            "youtube.com",
            "www.youtube.com",
            "m.youtube.com",
            "youtube-nocookie.com",
            "www.youtube-nocookie.com"

        ].includes(host)) {

            if (url.pathname === "/watch") {

                id = url.searchParams.get("v");

            } else {

                const match = url.pathname.match(
                    /^\/(?:shorts|embed|live)\/([^/]+)\/?$/
                );

                if (match) {
                    id = match[1];
                }
            }
        }

        if (!id || !/^[A-Za-z0-9_-]{11}$/.test(id)) {
            return null;
        }

        return id;

    } catch {

        return null;

    }
}

function addYouTubeVideo() {

    mediaError.textContent = "";

    if (countMedia("youtube") >= MEDIA_LIMITS.youtube.count) {

        mediaError.textContent =
            "Możesz dodać maksymalnie 3 filmy YouTube.";

        return;
    }

    const videoId = extractYouTubeId(
        youtubeInput.value
    );

    if (!videoId) {

        mediaError.textContent =
            "Podaj poprawny adres filmu YouTube.";

        return;
    }

    const duplicate = selectedMedia.some(media =>

        media.type === "youtube" &&
        media.videoId === videoId

    );

    if (duplicate) {

        mediaError.textContent =
            "Ten film został już dodany.";

        return;
    }

    selectedMedia.push({

        existing: false,

        type: "youtube",

        videoId: videoId,

        url: `https://www.youtube.com/watch?v=${videoId}`

    });

    youtubeInput.value = "";

    refreshMedia();
}

addYoutubeButton.addEventListener(
    "click",
    addYouTubeVideo
);

youtubeInput.addEventListener("keydown", event => {

    if (event.key === "Enter") {

        event.preventDefault();

        addYouTubeVideo();
    }

});


/* ========================================
   WCZYTANIE ISTNIEJĄCYCH MULTIMEDIÓW
   ======================================== */

function loadExistingMedia() {

    // Podczas tworzenia nowego posta lista będzie pusta

    const existing = JSON.parse(
        postForm.dataset.existingMedia || "[]"
    );

    if (!Array.isArray(existing)) {
        throw new Error("Nieprawidłowe dane multimediów.");
    }

    for (const media of existing) {

        if (
            !["image", "video", "youtube"].includes(media.media_type) ||
            !/^[1-9][0-9]*$/.test(String(media.id))
        ) {
            throw new Error("Nieprawidłowe multimedia.");
        }

        const videoId = media.media_type === "youtube"
            ? extractYouTubeId(media.external_url || "")
            : null;

        selectedMedia.push({

            existing: true,

            id: String(media.id),

            type: media.media_type,

            filePath: media.file_path,

            videoId: videoId,

            url: videoId
                ? `https://www.youtube.com/watch?v=${videoId}`
                : null,

            altText: media.alt_text || ""

        });
    }
}


/* ========================================
   SYNCHRONIZACJA FORMULARZA
   ======================================== */

function updateMediaInputs() {

    const imageTransfer = new DataTransfer();
    const videoTransfer = new DataTransfer();

    const youtubeUrls = [];
    const mediaOrder = [];

    let imageIndex = 0;
    let videoIndex = 0;
    let youtubeIndex = 0;

    for (const media of selectedMedia) {

        // Istniejące multimedia nie są ponownie przesyłane

        if (media.existing) {

            mediaOrder.push(
                `existing:${media.id}`
            );

            continue;
        }

        switch (media.type) {

            case "image":

                imageTransfer.items.add(media.file);

                mediaOrder.push(
                    `image:${imageIndex++}`
                );

                break;

            case "video":

                videoTransfer.items.add(media.file);

                mediaOrder.push(
                    `video:${videoIndex++}`
                );

                break;

            case "youtube":

                youtubeUrls.push(media.url);

                mediaOrder.push(
                    `youtube:${youtubeIndex++}`
                );

                break;
        }
    }

    imageInput.files = imageTransfer.files;
    videoInput.files = videoTransfer.files;

    youtubeUrlsInput.value = JSON.stringify(youtubeUrls);
    mediaOrderInput.value = JSON.stringify(mediaOrder);
}


/* ========================================
   DODAWANIE NOWYCH PLIKÓW
   ======================================== */

function addFiles(files, type) {

    const config = MEDIA_LIMITS[type];
    const errors = [];

    for (const file of files) {

        if (countMedia(type) >= config.count) {

            errors.push(
                `Przekroczono limit: ${config.count} plików tego typu.`
            );

            break;
        }

        if (!config.types.includes(file.type)) {

            errors.push(
                `Niedozwolony format: ${file.name}`
            );

            continue;
        }

        if (file.size === 0 || file.size > config.size) {

            errors.push(
                `Nieprawidłowy rozmiar: ${file.name}`
            );

            continue;
        }

        const duplicate = selectedMedia.some(media =>

            !media.existing &&
            media.type === type &&
            media.file &&
            media.file.name === file.name &&
            media.file.size === file.size &&
            media.file.lastModified === file.lastModified

        );

        if (duplicate) {
            continue;
        }

        selectedMedia.push({

            existing: false,

            type: type,

            file: file,

            previewUrl: URL.createObjectURL(file)

        });
    }

    mediaError.textContent = errors.join(" ");

    refreshMedia();
}

imageInput.addEventListener("change", () => {

    addFiles(
        Array.from(imageInput.files),
        "image"
    );

});

videoInput.addEventListener("change", () => {

    addFiles(
        Array.from(videoInput.files),
        "video"
    );

});


/* ========================================
   USUWANIE I ZMIANA KOLEJNOŚCI
   ======================================== */

function removeMedia(index) {

    const media = selectedMedia[index];

    if (media.previewUrl) {
        URL.revokeObjectURL(media.previewUrl);
    }

    selectedMedia.splice(index, 1);

    mediaError.textContent = "";

    refreshMedia();
}

function moveMedia(index, direction) {

    const newIndex = index + direction;

    if (
        newIndex < 0 ||
        newIndex >= selectedMedia.length
    ) {
        return;
    }

    [
        selectedMedia[index],
        selectedMedia[newIndex]
    ] = [
        selectedMedia[newIndex],
        selectedMedia[index]
    ];

    refreshMedia();
}


/* ========================================
   PODGLĄD MULTIMEDIÓW
   ======================================== */

function createMediaButton(text, label, handler) {

    const button = document.createElement("button");

    button.type = "button";
    button.className = "media-control-button";
    button.textContent = text;

    button.setAttribute("aria-label", label);
    button.title = label;

    button.addEventListener("click", handler);

    return button;
}

function renderMediaPreview() {

    mediaPreview.replaceChildren();

    mediaCount.textContent =
        `${selectedMedia.length} / 16`;

    mediaEmpty.hidden = selectedMedia.length > 0;

    selectedMedia.forEach((media, index) => {

        const card = document.createElement("article");
        card.className = "media-preview-card";

        const typeLabel = document.createElement("span");
        typeLabel.className = "media-type-badge";

        const position = document.createElement("span");
        position.className = "media-position";
        position.textContent = index + 1;

        const filename = document.createElement("span");
        filename.className = "media-filename";

        // Źródło lokalnego pliku

        const source = media.existing
            ? (
                isLocalMediaPath(media.filePath)
                    ? mediaFileUrl(media.filePath)
                    : null
            )
            : media.previewUrl;

        // Zdjęcie

        if (media.type === "image") {

            const image = document.createElement("img");

            if (source) {
                image.src = source;
            }

            image.alt = media.existing
                ? media.altText || "Zdjęcie aktualności"
                : media.file.name;

            typeLabel.textContent = "Zdjęcie";

            filename.textContent = media.existing
                ? "Zapisane zdjęcie"
                : media.file.name;

            card.appendChild(image);
        }

        // Film z dysku

        if (media.type === "video") {

            const video = document.createElement("video");

            if (source) {
                video.src = source;
            }

            video.controls = true;
            video.preload = "metadata";
            video.playsInline = true;

            typeLabel.textContent = "Film";

            filename.textContent = media.existing
                ? "Zapisany film"
                : `${media.file.name} (${formatFileSize(media.file.size)})`;

            card.appendChild(video);
        }

        // YouTube

        if (media.type === "youtube") {

            const preview = document.createElement("div");
            preview.className = "youtube-preview";

            const icon = document.createElement("span");
            icon.className = "youtube-play-icon";
            icon.textContent = "▶";

            preview.appendChild(icon);

            if (media.url) {

                const link = document.createElement("a");

                link.href = media.url;
                link.target = "_blank";
                link.rel = "noopener noreferrer";
                link.textContent = "Otwórz film";

                preview.appendChild(link);
            }

            typeLabel.textContent = "YouTube";

            filename.textContent = media.videoId
                ? `YouTube: ${media.videoId}`
                : "Nieprawidłowy adres YouTube";

            card.appendChild(preview);
        }

        // Informacja czy plik jest nowy lub zapisany

        typeLabel.textContent += media.existing
            ? " · Zapisane"
            : " · Nowe";

        filename.title = filename.textContent;

        card.appendChild(typeLabel);
        card.appendChild(position);
        card.appendChild(filename);

        // Przyciski sterujące

        const controls = document.createElement("div");
        controls.className = "media-controls";

        const moveUp = createMediaButton(

            "↑",
            "Przesuń wcześniej",
            () => moveMedia(index, -1)

        );

        moveUp.disabled = index === 0;

        const moveDown = createMediaButton(

            "↓",
            "Przesuń później",
            () => moveMedia(index, 1)

        );

        moveDown.disabled =
            index === selectedMedia.length - 1;

        const remove = createMediaButton(

            "Usuń",
            "Usuń multimedia",
            () => removeMedia(index)

        );

        remove.classList.add("media-delete-control");

        controls.append(
            moveUp,
            moveDown,
            remove
        );

        card.appendChild(controls);

        mediaPreview.appendChild(card);

    });
}

function refreshMedia() {

    updateMediaInputs();

    renderMediaPreview();
}


/* ========================================
   ZAPIS FORMULARZA
   ======================================== */

postForm.addEventListener("submit", event => {

    if (quill.getText().trim().length === 0) {

        event.preventDefault();

        contentError.textContent =
            "Treść aktualności jest wymagana.";

        quill.focus();

        return;
    }

    if (youtubeInput.value.trim() !== "") {

        event.preventDefault();

        mediaError.textContent =
            "Dodaj wpisany film YouTube lub usuń jego adres.";

        youtubeInput.focus();

        return;
    }

    try {

        contentInput.value = quill.getSemanticHTML();

        updateMediaInputs();

        saveButton.disabled = true;

        saveButton.textContent = "Zapisywanie...";

    } catch (error) {

        event.preventDefault();

        mediaError.textContent =
            "Nie udało się przygotować formularza do zapisu.";

        console.error(error);
    }

});


/* ========================================
   INICJALIZACJA
   ======================================== */

try {

    loadExistingMedia();

    refreshMedia();

    saveButton.disabled = false;

} catch (error) {

    mediaError.textContent =
        "Nie udało się zainicjalizować formularza.";

    saveButton.disabled = true;

    console.error(error);
}

// Przywrócenie przycisku po powrocie w przeglądarce

window.addEventListener("pageshow", event => {

    if (event.persisted) {

        saveButton.disabled = false;
        saveButton.textContent = originalButtonText;

    }

});

function mediaFileUrl(path) {

    const filename = path.split("/").pop();

    return `/media-file.php?file=${encodeURIComponent(filename)}`;

}