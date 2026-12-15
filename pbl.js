let currentEligibility = null;
let selectedApplicationScheme = "";
let signedInUser = null;
let authMode = "login";
let authCsrfToken = "";
let returnToApplicationAfterSignIn = false;
let returnToEligibilityAfterSignIn = false;
let authStatusPromise = null;

const scholarships = [
    { name: "AICTE Pragati Scholarship", gender: "Female" },
    { name: "PM-USP Central Sector Scholarship", gender: null },
    { name: "SC / ST Student Scholarship", gender: null },
    { name: "AICTE Swanath Scholarship", gender: null },
    { name: "National Means-cum-Merit Scholarship", gender: null },
    { name: "Post Matric Scholarship for OBC Students", gender: null },
    { name: "Post Matric Minority Scholarship", gender: null },
    { name: "Indira Gandhi Scholarship for Single Girl Child", gender: "Female" },
    { name: "Inspire Scholarship", gender: null },
    { name: "Ishan Uday Special Scholarship", gender: null },
    { name: "Prime Minister's Scholarship Scheme", gender: null },
    { name: "Kotak Kanya Scholarship", gender: "Female" },
    { name: "Reliance Foundation Undergraduate Scholarship", gender: null },
    { name: "Tata Capital Pankh Scholarship", gender: null },
    { name: "HDFC Bank Parivartan ECSS Scholarship", gender: null },
    { name: "Dr. Ambedkar Post-Matric Scholarship", gender: null },
    { name: "Central Sector Scheme of Top Class Education for SC", gender: null },
    { name: "Post-Matric Scholarship for Persons with Disabilities", gender: null },
    { name: "ONGC Scholarship", gender: null },
    { name: "LIC Golden Jubilee Scholarship", gender: null },
    { name: "National Overseas Scholarship", gender: null },
    { name: "UGC PG Scholarship for University Rank Holders", gender: null },
    { name: "AICTE Saksham Scholarship", gender: null },
    { name: "CBSE Merit Scholarship Scheme", gender: null }
];

function renderScholarships() {
    const container = document.getElementById("scholarshipContainer");
    if (!container) {
        return;
    }
    container.replaceChildren();
    scholarships.forEach((scholarship) => {
        const card = document.createElement("article");
        card.className = "scheme-card";

        const title = document.createElement("h3");
        title.textContent = scholarship.name;
        card.appendChild(title);

        container.appendChild(card);
    });
}

async function loadAuthStatus() {
    try {
        const response = await fetch("auth.php");
        const data = await response.json();
        if (!response.ok) {
            throw new Error(data.error || "Unable to check sign-in status.");
        }
        signedInUser = data.signedIn ? data.user : null;
        authCsrfToken = data.csrfToken || "";
        updateAccountButton();
        if (signedInUser) {
            showScholarships();
        }
    } catch (error) {
        console.error("Unable to check sign-in status:", error);
    }
}

function updateAccountButton() {
    const button = document.getElementById("headerAccountButton");
    const exploreButton = document.getElementById("exploreScholarshipsButton");
    if (signedInUser) {
        button.textContent = `Sign Out · ${signedInUser.name.split(" ")[0]}`;
        button.onclick = signOut;
        if (exploreButton) {
            exploreButton.textContent = "Explore Scholarships";
        }
    } else {
        button.textContent = "Sign In";
        button.onclick = openAuthModal;
        if (exploreButton) {
            exploreButton.textContent = "Sign In to Explore Scholarships";
        }
    }
}

function openAuthModal() {
    if (signedInUser) {
        return;
    }
    setAuthMode("login");
    document.getElementById("authModal").hidden = false;
    document.getElementById("authEmail").focus();
}

function closeAuthModal() {
    document.getElementById("authModal").hidden = true;
    document.getElementById("authForm").reset();
    returnToEligibilityAfterSignIn = false;
}

function setAuthMode(mode) {
    authMode = mode;
    const register = mode === "register";
    document.getElementById("loginTab").classList.toggle("active", !register);
    document.getElementById("registerTab").classList.toggle("active", register);
    document.getElementById("registerNameField").hidden = !register;
    document.getElementById("authName").required = register;
    document.getElementById("authPassword").autocomplete =
        register ? "new-password" : "current-password";
    document.getElementById("authTitle").textContent =
        register ? "Create your account" : "Sign in to access scholarships";
    document.getElementById("authDescription").textContent =
        register ? "Create an account to check eligibility and apply." : "Use your student account to check eligibility and apply.";
    document.getElementById("authSubmit").textContent =
        register ? "Create Account" : "Sign In";
    document.getElementById("authStatus").textContent = "";
}

async function submitAuth(event) {
    event.preventDefault();
    const form = document.getElementById("authForm");
    if (!form.reportValidity()) {
        return;
    }

    const status = document.getElementById("authStatus");
    const submitButton = document.getElementById("authSubmit");
    const body = new URLSearchParams(new FormData(form));
    body.set("action", authMode);
    body.set("csrf_token", authCsrfToken);
    status.textContent = "Please wait...";
    submitButton.disabled = true;

    try {
        const response = await fetch("auth.php", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body
        });
        const data = await response.json();
        if (!response.ok) {
            throw new Error(data.error || "Unable to process sign-in.");
        }
        signedInUser = data.user;
        authCsrfToken = data.csrfToken || authCsrfToken;
        updateAccountButton();
        const shouldOpenEligibility = returnToEligibilityAfterSignIn;
        returnToEligibilityAfterSignIn = false;
        closeAuthModal();
        if (returnToApplicationAfterSignIn && selectedApplicationScheme) {
            returnToApplicationAfterSignIn = false;
            openApplication(selectedApplicationScheme);
        } else if (shouldOpenEligibility) {
            showForm();
        } else {
            showScholarships();
        }
    } catch (error) {
        status.textContent = error.message;
    } finally {
        submitButton.disabled = false;
    }
}

async function signOut() {
    const body = new URLSearchParams({
        action: "logout",
        csrf_token: authCsrfToken
    });
    try {
        const response = await fetch("auth.php", {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body
        });
        const data = await response.json();
        if (!response.ok) {
            throw new Error(data.error || "Unable to sign out.");
        }
        signedInUser = null;
        selectedApplicationScheme = "";
        returnToApplicationAfterSignIn = false;
        returnToEligibilityAfterSignIn = false;
        currentEligibility = null;
        document.getElementById("application-panel").hidden = true;
        document.getElementById("eligibility-form").style.display = "none";
        document.getElementById("scholarship-page").style.display = "none";
        document.getElementById("welcome").style.display = "block";
        document.getElementById("home").style.display = "block";
        document.getElementById("result").replaceChildren();
        document.getElementById("eligibilityForm").reset();
        updateAccountButton();
        window.scrollTo({ top: 0, behavior: "smooth" });
    } catch (error) {
        console.error("Unable to sign out:", error);
        window.alert(error.message || "Unable to sign out. Please try again.");
    }
}

function scrollToScholarships() {
    showScholarships();
}

function scrollToPortal() {
    document.getElementById("home").scrollIntoView({ behavior: "smooth", block: "center" });
}

function showDocuments() {
    const panel = document.getElementById("documentPanel");
    panel.hidden = false;
    panel.scrollIntoView({ behavior: "smooth", block: "center" });
}

async function showEligibilityOptions() {
    if (authStatusPromise) {
        await authStatusPromise;
    }
    if (!signedInUser) {
        returnToEligibilityAfterSignIn = true;
        openAuthModal();
        return;
    }
    showForm();
}

function showScholarships() {
    document.getElementById("welcome").style.display = "none";
    document.getElementById("home").style.display = "none";
    document.getElementById("scholarship-page").style.display = "block";
    document.getElementById("scholarship-page").scrollIntoView({ behavior: "smooth" });
}

function showForm(gender) {
    if (!signedInUser) {
        openAuthModal();
        return;
    }
    document.getElementById("welcome").style.display = "none";
    document.getElementById("home").style.display = "none";
    document.getElementById("scholarship-page").style.display = "none";
    document.getElementById("eligibility-form").style.display = "block";
    document.getElementById("application-panel").hidden = true;
    document.getElementById("result").replaceChildren();
    document.getElementById("selectedScheme").textContent = "Check your eligibility for available scholarships";
    if (gender) {
        document.getElementById("gender").value = gender;
    }
    updateGenderQuestions(gender);
    window.scrollTo({ top: 0, behavior: "smooth" });
}

function updateGenderQuestions(gender) {
    const pragatiQuestion = document.getElementById("pragatiQuestion");
    const pragatiInput = document.getElementById("pragatiFamilyLimit");
    const isMale = gender === "Male";

    pragatiQuestion.hidden = isMale;
    pragatiInput.required = !isMale;
    if (isMale) {
        pragatiInput.value = "no";
    }
}

async function checkEligibility(event) {
    event.preventDefault();
    if (!signedInUser) {
        openAuthModal();
        return;
    }

    const form = document.getElementById("eligibilityForm");
    if (!form.reportValidity()) {
        return;
    }

    const result = document.getElementById("result");
    result.textContent = "Checking your details...";
    document.getElementById("application-panel").hidden = true;

    try {
        const response = await fetch("eligibility.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/x-www-form-urlencoded"
            },
            body: new URLSearchParams(new FormData(form))
        });
        const data = await response.json();

        if (!response.ok) {
            throw new Error(data.error || "Unable to check eligibility.");
        }

        try {
            await fetch("save_details.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/x-www-form-urlencoded"
                },
                body: new URLSearchParams(new FormData(form))
            });
        } catch (saveError) {
            console.error("Unable to save student details:", saveError);
        }

        currentEligibility = data.student;
        result.replaceChildren();

        const box = document.createElement("div");
        box.className = "result-box";

        const heading = document.createElement("h3");
        heading.textContent = `Hello ${data.student.name}!`;
        box.appendChild(heading);

        const note = document.createElement("p");
        note.textContent = "Preliminary matches only. The scheme authority makes the final eligibility decision.";
        box.appendChild(note);

        if (data.schemes.length === 0) {
            const message = document.createElement("p");
            message.textContent = "No matching schemes were found. Review your answers or check the scheme conditions.";
            box.appendChild(message);
        } else {
            const message = document.createElement("p");
            message.textContent = "You may start an application for these matching schemes in this portal:";
            box.appendChild(message);

            const list = document.createElement("ul");
            data.schemes.forEach((scheme) => {
                const item = document.createElement("li");
                const button = document.createElement("button");
                button.type = "button";
                button.className = "apply-button";
                button.textContent = `Apply: ${scheme}`;
                button.addEventListener("click", () => openApplication(scheme));
                item.appendChild(button);
                list.appendChild(item);
            });
            box.appendChild(list);
        }

        result.appendChild(box);
    } catch (error) {
        console.error(error);
        result.textContent = error.message || "Error connecting to the server.";
    }
}

function openApplication(scheme) {
    if (!currentEligibility) {
        return;
    }

    if (!signedInUser) {
        selectedApplicationScheme = scheme;
        returnToApplicationAfterSignIn = true;
        openAuthModal();
        return;
    }

    selectedApplicationScheme = scheme;
    document.getElementById("applicationScheme").value = scheme;
    document.getElementById("applicationSchemeName").textContent = scheme;
    document.getElementById("applicationStatus").textContent = "";
    document.getElementById("applicationForm").reset();
    document.getElementById("applicationScheme").value = scheme;

    const isScStScheme = scheme === "SC / ST Student Scholarship";
    const isSwanathScheme = scheme === "AICTE Swanath Scholarship";
    document.getElementById("casteCertificateField").hidden = !isScStScheme;
    document.getElementById("swanathProofField").hidden = !isSwanathScheme;
    document.getElementById("casteCertificateDocument").required = isScStScheme;
    document.getElementById("swanathProof").required = isSwanathScheme;
    document.getElementById("application-panel").hidden = false;
    document.getElementById("application-panel").scrollIntoView({ behavior: "smooth" });
}

async function submitApplication(event) {
    event.preventDefault();

    const form = document.getElementById("applicationForm");
    if (!form.reportValidity()) {
        return;
    }

    const requiredDocuments = [
        { file: "aadhaar", details: "aadhaarDetails", label: "Aadhaar card" },
        { file: "incomeCertificate", details: "incomeCertificateDetails", label: "Income certificate" },
        { file: "marksCard", details: "marksCardDetails", label: "Previous marks card" },
        { file: "collegeId", details: "collegeIdDetails", label: "College ID or admission proof" },
        { file: "bankPassbook", details: "bankPassbookDetails", label: "Bank passbook" }
    ];
    if (selectedApplicationScheme === "SC / ST Student Scholarship") {
        requiredDocuments.push({
            file: "casteCertificateDocument",
            details: "casteCertificateDetails",
            label: "SC/ST caste certificate"
        });
    }
    if (selectedApplicationScheme === "AICTE Swanath Scholarship") {
        requiredDocuments.push({
            file: "swanathProof",
            details: "swanathProofDetails",
            label: "Swanath circumstance proof"
        });
    }

    const missingDocument = requiredDocuments.find((entry) =>
        document.getElementById(entry.file).files.length === 0
        && !document.getElementById(entry.details).value.trim()
    );
    if (missingDocument) {
        const documentDetails = document.getElementById(missingDocument.details);
        document.getElementById("applicationStatus").textContent =
            `Upload or enter details for ${missingDocument.label}.`;
        documentDetails.focus();
        return;
    }

    const applicationData = new FormData(form);
    for (const [key, value] of new FormData(document.getElementById("eligibilityForm"))) {
        applicationData.set(key, value);
    }
    applicationData.set("scheme", selectedApplicationScheme);

    const status = document.getElementById("applicationStatus");
    const submitButton = form.querySelector('button[type="submit"]');
    status.textContent = "Submitting your application...";
    submitButton.disabled = true;

    try {
        const response = await fetch("submit_application.php", {
            method: "POST",
            body: applicationData
        });
        const data = await response.json();

        if (!response.ok) {
            throw new Error(data.error || "Unable to submit your application.");
        }

        status.textContent = `Application submitted successfully. Reference number: ${data.application_id}.`;
        form.reset();
    } catch (error) {
        console.error(error);
        status.textContent = error.message || "Error connecting to the server.";
    } finally {
        submitButton.disabled = false;
    }
}

function closeApplication() {
    document.getElementById("application-panel").hidden = true;
    document.getElementById("result").scrollIntoView({ behavior: "smooth" });
}

function goBack() {
    document.getElementById("eligibility-form").style.display = "none";
    document.getElementById("application-panel").hidden = true;
    document.getElementById("home").style.display = "none";
    document.getElementById("scholarship-page").style.display = "block";
    document.getElementById("result").replaceChildren();
    document.getElementById("eligibilityForm").reset();
    document.getElementById("selectedScheme").textContent = "";
    currentEligibility = null;
    selectedApplicationScheme = "";
    window.scrollTo({ top: 0, behavior: "smooth" });
}

authStatusPromise = loadAuthStatus();
renderScholarships();
