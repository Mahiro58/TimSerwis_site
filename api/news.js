document.addEventListener("DOMContentLoaded", async () => {

    const newsGrid = document.getElementById("news-grid");

    if (!newsGrid) return;

    try {

        const response = await fetch("/api/posts.php");

        if (!response.ok) {
            throw new Error("Błąd pobierania aktualności.");
        }

        const data = await response.json();

        if (!data.success || !Array.isArray(data.posts)) {
            throw new Error("Nieprawidłowe dane API.");
        }

        newsGrid.replaceChildren();

        if (data.posts.length === 0) {

            showMessage("Brak aktualności.");

            return;
        }

        for (const post of data.posts) {

            newsGrid.appendChild(createPostCard(post));

        }

    } catch (error) {

        console.error("Błąd aktualności:", error);

        newsGrid.replaceChildren();

        showMessage("Nie udało się załadować aktualności.");

    }

    function showMessage(text) {

        const message = document.createElement("p");

        message.className = "news-message";
        message.textContent = text;

        newsGrid.appendChild(message);
    }

});


/* ========================================
   TWORZENIE AKTUALNOŚCI
   ======================================== */

function createPostCard(post) {

    const card = document.createElement("article");
    card.className = "news-card";

    // Multimedia po lewej

    const media = Array.isArray(post.media)
        ? post.media.filter(isValidMedia)
        : [];

    if (media.length > 0) {

        card.appendChild(
            createMediaGallery(media, post.title)
        );

    }

    // Treść po prawej

    const content = document.createElement("div");
    content.className = "news-card-content";

    // Data publikacji

    if (post.published_date) {

        const date = new Date(
            `${post.published_date}T00:00:00Z`
        );

        if (!Number.isNaN(date.getTime())) {

            const time = document.createElement("time");

            time.className = "news-date";
            time.dateTime = post.published_date;

            time.textContent = date.toLocaleDateString(
                "pl-PL",
                {
                    day: "numeric",
                    month: "long",
                    year: "numeric",
                    timeZone: "UTC"
                }
            );

            content.appendChild(time);
        }
    }

    // Tytuł

    const title = document.createElement("h3");

    title.className = "news-title";
    title.textContent = post.title || "Aktualność";

    content.appendChild(title);

    // Sformatowana treść z Quill

    const description = document.createElement("div");

    description.className = "news-description";

    // HTML został oczyszczony przez API za pomocą HTML Purifier.

    description.innerHTML = post.content || "";

    content.appendChild(description);

    card.appendChild(content);

    return card;
}


/* ========================================
   WALIDACJA MULTIMEDIÓW
   ======================================== */

function isValidMedia(media) {

    if (!media || typeof media !== "object") {
        return false;
    }

    switch (media.media_type) {

        case "image":

            return /^\/uploads\/posts\/[a-f0-9]{32}\.(jpg|png|webp)$/
                .test(media.file_path || "");

        case "video":

            return /^\/uploads\/posts\/[a-f0-9]{32}\.(mp4|webm)$/
                .test(media.file_path || "");

        case "youtube":

            return /^[A-Za-z0-9_-]{11}$/
                .test(media.youtube_id || "");

        default:

            return false;
    }
}


/* ========================================
   GALERIA MULTIMEDIÓW
   ======================================== */

function createMediaGallery(media, postTitle) {

    const gallery = document.createElement("div");
    gallery.className = "news-gallery";

    const viewport = document.createElement("div");
    viewport.className = "news-gallery-viewport";

    gallery.appendChild(viewport);

    let currentIndex = 0;

    // Odnośnik awaryjny dla YouTube

    const youtubeLink = document.createElement("a");

    youtubeLink.className = "news-youtube-link";
    youtubeLink.textContent = "Otwórz film na YouTube";
    youtubeLink.target = "_blank";
    youtubeLink.rel = "noopener noreferrer";
    youtubeLink.hidden = true;

    gallery.appendChild(youtubeLink);

    // Przyciski galerii

    const controls = document.createElement("div");
    controls.className = "news-gallery-controls";

    const previousButton = document.createElement("button");

    previousButton.type = "button";
    previousButton.className = "news-gallery-button";
    previousButton.textContent = "‹";

    previousButton.setAttribute(
        "aria-label",
        "Poprzednie multimedia"
    );

    const nextButton = document.createElement("button");

    nextButton.type = "button";
    nextButton.className = "news-gallery-button";
    nextButton.textContent = "›";

    nextButton.setAttribute(
        "aria-label",
        "Następne multimedia"
    );

    const counter = document.createElement("span");

    counter.className = "news-gallery-counter";
    counter.setAttribute("aria-live", "polite");

    controls.append(
        previousButton,
        counter,
        nextButton
    );

    if (media.length > 1) {

        gallery.appendChild(controls);

    }

    function renderMedia() {

        // Zmiana elementu zatrzymuje również poprzedni film

        viewport.replaceChildren();

        youtubeLink.hidden = true;
        youtubeLink.removeAttribute("href");

        const item = media[currentIndex];

        // Zdjęcie

        if (item.media_type === "image") {

            const image = document.createElement("img");

            image.className = "news-gallery-image";

            image.src = mediaFileUrl(item.file_path);

            image.alt =
                item.alt_text ||
                postTitle ||
                "Zdjęcie aktualności";

            image.loading = "lazy";

            viewport.appendChild(image);
        }

        // Film MP4 lub WebM

        if (item.media_type === "video") {

            const video = document.createElement("video");

            video.className = "news-gallery-video";

            video.src = mediaFileUrl(item.file_path);
            video.controls = true;
            video.preload = "metadata";
            video.playsInline = true;

            viewport.appendChild(video);
        }

        // Film YouTube

        if (item.media_type === "youtube") {

            const playButton = document.createElement("button");

            playButton.type = "button";
            playButton.className = "news-youtube-preview";

            const playIcon = document.createElement("span");

            playIcon.className = "news-youtube-play";
            playIcon.textContent = "▶";

            const label = document.createElement("span");

            label.textContent = "Odtwórz film z YouTube";

            playButton.append(playIcon, label);

            playButton.addEventListener("click", () => {

                const iframe = document.createElement("iframe");

                iframe.className = "news-gallery-iframe";

                iframe.src =
                    `https://www.youtube-nocookie.com/embed/${item.youtube_id}?autoplay=1`;

                iframe.title = postTitle || "Film YouTube";

                iframe.allow =
                    "autoplay; encrypted-media; picture-in-picture; fullscreen";

                iframe.allowFullscreen = true;

                iframe.referrerPolicy =
                    "strict-origin-when-cross-origin";

                viewport.replaceChildren(iframe);

            });

            viewport.appendChild(playButton);

            youtubeLink.href =
                `https://www.youtube.com/watch?v=${item.youtube_id}`;

            youtubeLink.hidden = false;
        }

        // Licznik

        counter.textContent =
            `${currentIndex + 1} / ${media.length}`;

    }

    previousButton.addEventListener("click", () => {

        currentIndex =
            (currentIndex - 1 + media.length) % media.length;

        renderMedia();

    });

    nextButton.addEventListener("click", () => {

        currentIndex =
            (currentIndex + 1) % media.length;

        renderMedia();

    });

    renderMedia();

    return gallery;
}

function mediaFileUrl(path) {

    const filename = path.split("/").pop();

    return `/media-file.php?file=${encodeURIComponent(filename)}`;

}