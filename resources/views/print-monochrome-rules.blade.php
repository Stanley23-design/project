/*
 * Keep cetak previews strictly monochrome. The unused :not() ID intentionally
 * gives these important rules enough specificity to beat Bootstrap color utilities.
 */
html,
html body:not(#print-monochrome-exempt),
html body *:not(#print-monochrome-exempt),
html body *:not(#print-monochrome-exempt)::before,
html body *:not(#print-monochrome-exempt)::after {
    color: #000 !important;
    -webkit-text-fill-color: #000 !important;
    background-color: #fff !important;
    background-image: none !important;
    border-color: #000 !important;
    outline-color: #000 !important;
    box-shadow: none !important;
    text-shadow: none !important;
}

body input,
body select,
body textarea,
body progress {
    accent-color: #000 !important;
}

body img,
body picture,
body svg {
    filter: grayscale(100%) !important;
}

body svg * {
    fill: #000 !important;
    stroke: #000 !important;
}
