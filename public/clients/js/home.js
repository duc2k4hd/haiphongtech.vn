(() => {
    const slides = document.querySelectorAll(".misutech_home_hero_slide");
    const dots = document.querySelectorAll(".misutech_home_hero_dot");
    let currentSlide = 0;
    let slideInterval;

    function showSlide(index) {
        if (slides.length === 0) return;

        slides.forEach((slide, i) => {
            if (i === index) {
                slide.style.opacity = "1";
                slide.style.transform = "scale(1)";
                slide.style.pointerEvents = "auto";
                slide.style.zIndex = "1";
                if (dots[i]) dots[i].setAttribute("aria-current", "true");
            } else {
                slide.style.opacity = "0";
                slide.style.transform = "scale(1.05)";
                slide.style.pointerEvents = "none";
                slide.style.zIndex = "0";
                if (dots[i]) dots[i].setAttribute("aria-current", "false");
            }
        });
        currentSlide = index;
    }

    function nextSlide() {
        if (slides.length <= 1) return;
        showSlide((currentSlide + 1) % slides.length);
    }

    function startSlider() {
        if (slides.length > 1) {
            slideInterval = setInterval(nextSlide, 5000);
        }
    }

    function resetSlider() {
        clearInterval(slideInterval);
        startSlider();
    }

    dots.forEach((dot, index) => {
        dot.addEventListener("click", () => {
            showSlide(index);
            resetSlider();
        });
    });

    startSlider();
})();
