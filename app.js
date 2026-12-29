document.addEventListener("DOMContentLoaded", () => {
    const hamburger = document.querySelector(".hamburger");
    const navbarMenu = document.querySelector(".navbar_menu");

    if (hamburger && navbarMenu) {
        hamburger.addEventListener("click", () => {
            hamburger.classList.toggle("active");
            navbarMenu.classList.toggle("active");
        });
    }

    if (document.querySelector(".swiper-container") && typeof Swiper !== "undefined") {
        new Swiper(".swiper-container", {
            slidesPerView: 1,
            spaceBetween: 20,
            loop: true,
            navigation: {
                nextEl: ".swiper-button-next",
                prevEl: ".swiper-button-prev"
            },
            pagination: { el: ".swiper-pagination", clickable: true },
            breakpoints: {
                480: { slidesPerView: 1 },
                768: { slidesPerView: 2 },
                1024: { slidesPerView: 4 }
            }
        });
    }

    const slides = document.querySelectorAll(".gallery-slide");
    if (slides.length) {
        let index = 0;
        const showSlides = () => {
            slides.forEach((slide, i) => slide.classList.toggle("active", i === index));
            index = (index + 1) % slides.length;
        };
        showSlides();
        if (slides.length > 1) setInterval(showSlides, 4000);
    }

    const navbar = document.querySelector(".navbar");
    if (navbar) {
        const onScroll = () => navbar.classList.toggle("scrolled", window.scrollY > 50);
        onScroll();
        window.addEventListener("scroll", onScroll, { passive: true });
    }

    const container = document.getElementById("timserwis-posts");
    if (container) loadTimSerwisPosts(container);
});

async function loadTimSerwisPosts(container) {
    container.setAttribute("aria-busy", "true");
    container.textContent = "Wczytywanie aktualności…";

    try {
        const response = await fetch("/posts-feed.php", { cache: "no-store" });
        if (!response.ok) throw new Error("Błąd odczytu aktualności.");
        const data = await response.json();
        if (!Array.isArray(data.posts)) throw new Error("Nieprawidłowa odpowiedź.");

        container.replaceChildren();

        if (!data.posts.length) {
            container.textContent = "Nie ma jeszcze aktualności.";
            return;
        }

        for (const post of data.posts) {
            const card = document.createElement("article");
            card.className = "tim-post";

            const gallery = document.createElement("div");
            gallery.className = "tim-post-media";

            for (const item of Array.isArray(post.media) ? post.media : []) {
                const element = renderTimSerwisMedia(item, post.title);
                if (element) gallery.append(element);
            }

            if (gallery.childElementCount > 0) card.append(gallery);
            else card.classList.add("tim-post-no-media");

            const info = document.createElement("div");
            info.className = "tim-post-info";

            const date = document.createElement("time");
            const day = String(post.published_at || "").slice(0, 10);
            if (/^\d{4}-\d{2}-\d{2}$/.test(day)) {
                const parsed = new Date(day + "T12:00:00");
                if (!Number.isNaN(parsed.getTime())) {
                    date.dateTime = day;
                    date.textContent = new Intl.DateTimeFormat("pl-PL", { dateStyle: "long" }).format(parsed);
                    info.append(date);
                }
            }

            const title = document.createElement("h2");
            title.textContent = String(post.title || "");
            info.append(title);

            const content = document.createElement("div");
            content.className = "tim-post-content";
            // Tylko treść z własnego endpointu posts-feed.php, oczyszczona
            // po stronie serwera przez HTML Purifier.
            content.innerHTML = typeof post.content_html === "string" ? post.content_html : "";
            info.append(content);

            card.append(info);
            container.append(card);
        }
    } catch (error) {
        console.error(error);
        container.textContent = "Nie udało się wczytać aktualności.";
    } finally {
        container.removeAttribute("aria-busy");
    }
}

function renderTimSerwisMedia(item, title) {
    if (!item || typeof item !== "object") return null;

    if (item.type === "youtube" && /^[A-Za-z0-9_-]{11}$/.test(item.video_id || "")) {
        const player = document.createElement("iframe");
        player.className = "tim-post-video";
        player.src = "https://www.youtube-nocookie.com/embed/" + item.video_id;
        player.title = "Film YouTube – " + String(title || "aktualność");
        player.loading = "lazy";
        player.allow = "accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share";
        player.allowFullscreen = true;
        player.referrerPolicy = "strict-origin-when-cross-origin";
        return player;
    }

    const filename = typeof item.filename === "string" ? item.filename : "";
    const url = "/media-file.php?file=" + encodeURIComponent(filename);

    if (item.type === "image" && /^[a-f0-9]{32}\.(jpg|png|webp)$/.test(filename)) {
        const image = document.createElement("img");
        image.src = url;
        image.alt = String(item.alt || "Zdjęcie – " + (title || "aktualność"));
        image.loading = "lazy";
        image.decoding = "async";
        return image;
    }

    if (item.type === "video" && /^[a-f0-9]{32}\.(mp4|webm)$/.test(filename)) {
        const video = document.createElement("video");
        video.className = "tim-post-video";
        video.src = url;
        video.controls = true;
        video.preload = "metadata";
        video.playsInline = true;
        return video;
    }
    return null;
}
