# TECHNICAL SPECIFICATION
# Smart Furniture & 3D Interior Design Platform

**Document Version:** 1.0
**Project Type:** Cross-platform Mobile Application
**Target Platforms:** Android & iOS
**Project Stage:** Functional Prototype (MVP)
**Primary Market:** Algeria
**Languages:** Arabic, French, English

---

## 1. Project Overview

### 1.1. Project Concept

The project is a mobile platform connecting furniture stores (Meubles) with customers through 3D scanning, AI-assisted interior design, and interactive 3D visualization.

The platform allows furniture merchants to digitize their real furniture products and publish them in a 3D catalog.

Customers can scan their rooms, enter their exact dimensions and budget, and generate a complete interior design using real furniture products available in registered stores.

Customers can then explore the designed room in a fully interactive 3D environment, move furniture, replace items, add or remove products, and see the total price update instantly.

**Core Principle:** The AI must never generate imaginary furniture products. Every furniture object placed inside the customer's room must correspond to an actual 3D product uploaded by a registered merchant.

### 1.2. Main Objectives

- Digitize traditional furniture stores.
- Convert real furniture into reusable 3D assets.
- Build a centralized 3D furniture catalog.
- Allow customers to scan and reconstruct their rooms.
- Generate furniture arrangements according to room dimensions and budget.
- Provide an interactive 3D walkthrough experience.
- Connect every furniture item to its original merchant.
- Support shopping from one store or multiple stores.

### 1.3. User Roles

- **Merchant** — furniture store owner who manages products and catalog information.
- **Customer** — user who wants to design and furnish their room.
- **Administrator** — manages users, merchants, products, and reported content.

---

## 2. Application Structure

One mobile application with role-based interfaces.

### 2.1. Merchant Mode

- Merchant registration and login.
- Store profile management (logo, cover image, location, contact information).
- Product scanning using photos or video.
- 3D model generation and upload.
- Product information: dimensions, prices, colors and variants.
- Product publishing, editing and visibility management.
- Optional stock visibility.
- Product catalog management.
- View customer inquiries.

### 2.2. Customer Mode

- Customer registration and login.
- Browse furniture stores and catalogs; search and filter furniture.
- View 3D furniture models.
- Scan room using the phone camera; enter room dimensions.
- Set a furnishing budget; choose a single store or multiple stores.
- Generate AI-assisted room designs.
- Explore the room in 3D; move, rotate, add, remove, and replace furniture.
- View individual product prices and total design cost.
- Save designs, contact merchants, submit purchase inquiries.

### 2.3. Navigation Structure

**Customer:** Home · Stores · Design My Room · Saved Designs · Profile

**Merchant:** Dashboard · My Products · Add Product · Customer Inquiries · Store Profile

---

## 3. Merchant Product Scanning System

### 3.1. Objective

Allow merchants to transform their real furniture into accurate and reusable 3D models using a smartphone.

### 3.2. Supported Scanning Methods

**Method A: Photo Scanning** — multiple photos from different angles: front, back, left, right, top, and additional detail views.

**Method B: Video Scanning** — the merchant records a video while moving around the furniture. The app uploads it; the processing system extracts suitable frames and uses photogrammetry to reconstruct a 3D object.

### 3.3. 3D Generation Pipeline

1. Capture images or video.
2. Upload original media.
3. Create a processing job.
4. Extract frames from the video.
5. Perform image quality validation.
6. Run photogrammetry reconstruction.
7. Generate a textured 3D mesh.
8. Clean and optimize the mesh.
9. Apply scale calibration.
10. Export the model in GLB format.
11. Upload the final model.
12. Make the model available for merchant approval.

**Recommended tools:** OpenCV (image processing, frame extraction), COLMAP (photogrammetry), Meshroom or equivalent, Blender (cleanup, materials, optimization), glTF/GLB (final format).

For the initial prototype, reconstruction can be assisted by a processing operator. The application should still provide the complete capture, upload, processing status, and approval workflow. Fully automatic, high-quality reconstruction is a separate technical milestone.

### 3.4. Product Information

| Field | Requirement |
|---|---|
| Product name | Required |
| Category | Required |
| Description | Optional |
| Product price | Required |
| Length | Required |
| Width | Required |
| Height | Required |
| 3D model | Required before publishing |
| Product images | Required |
| Color variants | Optional |
| Materials | Optional |
| Stock quantity | Optional |
| Stock visibility | Merchant-controlled |

### 3.5. 3D Model Requirements

- Format: GLB.
- Real-world dimensions: meters.
- Correct object origin and orientation.
- PBR materials.
- Optimized polygon count.
- Compressed textures.
- Mobile-friendly rendering.
- Level of Detail (LOD) where necessary.

**Important:** The 3D model must preserve the actual product's proportions and dimensions. A visually attractive model with incorrect dimensions must not be used for room fitting.

---

## 4. Customer Room Scanning System

### 4.1. Objective

Allow customers to scan their actual rooms and create a 3D environment suitable for furniture placement.

### 4.2. Room Capture Process

1. Open the room scanning feature.
2. Grant camera permission.
3. Move around the room while recording it.
4. Capture different walls and corners.
5. Enter the actual room dimensions.
6. Confirm the room information.

**Required dimensions:** length, width, height.

**Optional information:** door positions and dimensions, window positions and dimensions, wall openings, fixed obstacles, existing furniture that must remain.

### 4.3. Room Reconstruction

The system combines camera information and manually entered dimensions. The prototype generates a 3D room containing four walls, floor, ceiling, doors, windows, and optional obstacles.

For the first MVP, room geometry can be generated from the entered dimensions, with the scan serving as visual reference and supporting the placement of doors and windows. Customers can correct measurements and object positions before generating the design.

### 4.4. Recommended Technologies

- **Android:** ARCore, ARCore Depth API (supported devices), CameraX or Flutter camera.
- **iOS:** ARKit, RoomPlan (supported devices).
- **Cross-platform:** Flutter camera interface, native scanning modules via platform channels, Unity for the interactive 3D room.

Device compatibility must be checked before enabling advanced scanning features.

---

## 5. AI Interior Design Engine

### 5.1. Objective

Automatically select and arrange real furniture products based on the customer's room dimensions, selected stores, and available budget.

### 5.2. Input Data

Room length, width, height; door and window positions; room category; customer budget; selected merchant(s); furniture catalog with dimensions, prices, and variants.

### 5.3. Product Selection Logic

Only products from registered merchants' catalogs. Must respect:

1. Budget limitations.
2. Room dimensions.
3. Furniture dimensions.
4. Product compatibility.
5. Movement and walking space.
6. Door and window clearance.
7. Furniture category requirements.
8. Merchant selection.

### 5.4. Design Generation Workflow

1. Analyze room dimensions.
2. Determine available floor space.
3. Identify possible furniture categories.
4. Retrieve eligible products.
5. Filter products by price and dimensions.
6. Calculate possible furniture combinations.
7. Generate furniture placement coordinates.
8. Validate collisions and clearances.
9. Calculate the total price.
10. Return the best valid design options.

### 5.5. Budget Management

The budget is a **hard constraint**. Example: with a budget of 250,000 DZD, the combined price of selected products must not exceed 250,000 DZD.

The customer can choose one merchant, multiple merchants, or products from different stores. For multiple stores, the system calculates the total price and identifies the merchant responsible for each product.

If no valid combination exists, the system explains the problem and suggests a lower-cost combination or a change in requested furniture categories.

### 5.6. Important Technical Distinction

The AI engine is responsible for selection, recommendation, and placement. The 3D engine is responsible for rendering the selected real furniture models. The AI must not invent, generate, or substitute imaginary furniture products.

---

## 6. Interactive 3D Room Experience

### 6.1. Main Objective

An experience similar to a 3D video game, allowing customers to enter and explore their designed rooms — not a static image or a 360° panorama.

### 6.2. Required Features

First-person navigation; touch camera rotation; forward/backward and left/right movement; zoom; furniture selection, rotation, movement, replacement, deletion, addition; product information panel; real-time price calculation; save design.

### 6.3. Furniture Interaction

When a furniture object is selected, the app displays: product name, image, merchant name, price, dimensions, available variants, details. The customer can move, rotate, replace, or remove it.

### 6.4. Physical Constraints

The 3D environment must prevent furniture from:

- Overlapping walls.
- Passing through other furniture.
- Blocking doors.
- Overlapping windows.
- Exceeding available room space.

A placement validation system checks the furniture's bounding box before confirming its position.

### 6.5. Recommended Technology

**Unity** manages scene construction, GLB loading, placement, physics and collisions, first-person navigation, camera controls, lighting and materials, real-time rendering. **Flutter** manages the rest of the app. They communicate through a native bridge / platform channels.

---

## 7. Design Editor

### 7.1. Editing Tools

Add, remove, move, rotate, replace furniture; change product variants; undo; redo; reset design.

### 7.2. Live Budget Calculator

Every editing operation updates the total price immediately.

| Action | Price |
|---|---:|
| Initial design | 220,000 DZD |
| Replace bed | +15,000 DZD |
| Remove desk | -20,000 DZD |
| Add chair | +8,000 DZD |
| New total | 223,000 DZD |

Display: total price, remaining budget, number of selected products, products grouped by merchant. If the budget is exceeded, show a warning and suggest alternatives.

---

## 8. Shopping and Merchant Integration

### 8.1. Single-Store Shopping

The design engine selects products from one store's catalog only.

### 8.2. Multi-Store Shopping

Products can be combined from several stores (e.g. bed from Store A, wardrobe from Store B, nightstands from Store C). Each item remains linked to its original merchant.

### 8.3. Product Availability

Stock information is optional and merchant-controlled; public stock quantities are never required. Merchants confirm availability directly when they receive an inquiry.

### 8.4. Purchase Process (prototype)

1. Customer saves the design.
2. Customer views the product list.
3. Customer submits a purchase inquiry.
4. The system groups products by merchant.
5. Merchants receive their respective inquiries.
6. Merchants contact customers to confirm availability and details.

Online payments and delivery management are not required in the first prototype.

---

## 9. Technical Architecture

### 9.1. Technology Stack

| Component | Technology |
|---|---|
| Mobile Application | Flutter (Dart) |
| 3D Engine | Unity (C#) |
| Backend API | Laravel (PHP) |
| Database | MySQL |
| AI / Optimization | Python |
| API Communication | REST |
| Authentication | Laravel Sanctum |
| File Storage | S3-compatible storage |
| Image Processing | OpenCV |
| Photogrammetry | COLMAP / Meshroom |
| 3D Editing | Blender |
| 3D Format | GLB |
| Background Jobs | Laravel Queues + Redis |
| Push Notifications | Firebase Cloud Messaging |

### 9.2. System Architecture

```text
                 MOBILE APPLICATION
                        |
              ---------------------
              |                   |
          FLUTTER APP          UNITY 3D
              |             - Room Rendering
              |             - Furniture Placement
              |             - Navigation
              |             - Collision Detection
              -----------|--------
                         |
                    REST API
                         |
                   LARAVEL BACKEND
       ---------------------------------------
       |                 |                   |
   AUTH MODULE      MERCHANT MODULE     CUSTOMER MODULE
       ---------------------------------------
                         |
                 MYSQL DATABASE
       ---------------------------------------
       |                 |                   |
   AI ENGINE        3D PROCESSING       FILE STORAGE
   (Python)         (Photogrammetry)     (GLB / Images)
```

### 9.3. Responsibilities

- **Flutter:** authentication, navigation, UI, catalogs, merchant and customer dashboards, room scanning interface, API communication.
- **Unity:** 3D room and furniture rendering, navigation, object interaction, placement validation, 3D editing.
- **Laravel:** business logic, auth, users, merchants, products, catalog, design storage, budget calculation, purchase inquiries.
- **Python:** product scan processing, image processing, AI furniture selection, placement optimization.

---

## 10. Database Design

### 10.1. users
id BIGINT · full_name VARCHAR · email VARCHAR nullable · phone VARCHAR · password VARCHAR · role ENUM(customer, merchant, admin) · profile_image VARCHAR nullable · created_at · updated_at

### 10.2. stores
id · user_id · store_name · description TEXT · logo · cover_image · address · phone · latitude DECIMAL · longitude DECIMAL · is_active BOOLEAN

### 10.3. categories
id · name · parent_id nullable · image nullable — e.g. Bedrooms, Living Rooms, Sofas, Beds, Wardrobes, Tables, Chairs, Kitchens.

### 10.4. products
id · store_id · category_id · name · description · price DECIMAL · length · width · height · model_3d_url · thumbnail_url · scan_status ENUM · is_published BOOLEAN · show_stock BOOLEAN · stock_quantity INTEGER nullable · created_at

All product dimensions use a consistent unit — centimeters in the database.

### 10.5. product_variants
id · product_id · color · material · price_adjustment DECIMAL · model_3d_url nullable

### 10.6. rooms
id · user_id · name · room_type · length · width · height · scan_media_url nullable · room_model_url nullable · created_at

### 10.7. room_openings
id · room_id · opening_type ENUM(door, window) · wall_id · position_x · position_y · width · height

### 10.8. designs
id · user_id · room_id · name · budget · total_price · design_status · created_at · updated_at

### 10.9. design_products
id · design_id · product_id · variant_id nullable · position_x · position_y · position_z · rotation_y · quantity · unit_price_snapshot

The price snapshot preserves the price used when the design was created. Current prices must still be checked before an actual purchase.

### 10.10. purchase_inquiries
id · customer_id · design_id · total_price · status ENUM · created_at

### 10.11. inquiry_items
id · inquiry_id · product_id · store_id · quantity · price_snapshot

Additional tables can be added later: notifications, scan jobs, merchant settings, product images, design history.

---

## 11. Backend API Structure

All APIs are versioned under `/api/v1/`.

### 11.1. Authentication
```text
POST   /auth/register
POST   /auth/login
POST   /auth/logout
GET    /auth/me
POST   /auth/forgot-password
```

### 11.2. Merchant
```text
POST   /merchant/store
GET    /merchant/store
PUT    /merchant/store
GET    /merchant/products
POST   /merchant/products
GET    /merchant/products/{id}
PUT    /merchant/products/{id}
DELETE /merchant/products/{id}
POST   /merchant/products/{id}/scan
GET    /merchant/scans/{id}/status
POST   /merchant/products/{id}/publish
```

### 11.3. Customer
```text
GET    /stores
GET    /stores/{id}
GET    /products
GET    /products/{id}
GET    /categories
POST   /rooms
GET    /rooms
GET    /rooms/{id}
PUT    /rooms/{id}
POST   /designs/generate
GET    /designs
GET    /designs/{id}
PUT    /designs/{id}
DELETE /designs/{id}
```

### 11.4. Design and Shopping
```text
POST   /designs/{id}/products
DELETE /designs/{id}/products/{productId}
PUT    /designs/{id}/products/{productId}/position
POST   /designs/{id}/validate-budget
POST   /designs/{id}/recalculate
POST   /inquiries
GET    /inquiries
GET    /inquiries/{id}
```

All endpoints include authentication, authorization, input validation, and appropriate error responses.

---

## 12. UX/UI

### 12.1. Design Direction

Premium, modern, clean, professional: minimal interface, high-quality furniture photography, clear product cards, smooth transitions, intuitive navigation, responsive layouts, large 3D previews, consistent iconography, Arabic RTL, French and English localization.

### 12.2. Customer Screens

Splash · Onboarding · Login/Register · Home · Store Discovery · Store Profile · Product Catalog · Product Details · 3D Product Viewer · Room Scanning · Room Dimensions · Budget Selection · Merchant Selection · AI Design Generation · Design Results · Interactive 3D Room · Furniture Editing Panel · Budget Summary · Saved Designs · Purchase Inquiry · Profile

### 12.3. Merchant Screens

Merchant Onboarding · Store Registration · Dashboard · Product Catalog · Add New Product · Photo/Video Scanning · Scan Processing Status · 3D Model Preview · Product Dimensions · Product Pricing · Product Variants · Stock Visibility Settings · Publish Product · Customer Inquiries · Store Settings

---

## 13. Security and Performance

### 13.1. Security
Secure authentication, password hashing, role-based access control, merchant ownership verification, API rate limiting, secure file uploads with type validation, private room scan storage, protected user data, secure access to merchant resources.

### 13.2. Privacy
Room recordings may reveal private home interiors:
- Customers explicitly authorize camera access.
- Room scan media is not public by default.
- Customers control whether recordings are retained.
- Room images are not used for unrelated purposes without consent.
- Access to room media is restricted.

### 13.3. Performance
Compressed GLB models, texture compression, LOD, lazy loading, background processing, caching, limited simultaneous 3D objects, efficient lighting, progressive model loading. A fallback mode for devices that cannot handle advanced 3D rendering.

---

## 14. Prototype Development Plan

| Phase | Scope | Deliverable |
|---|---|---|
| 1. Foundation | Flutter project, Laravel, MySQL, auth, roles, navigation, store management | App foundation |
| 2. Merchant Catalog | Dashboard, products, images, dimensions, prices, 3D upload, publishing (use pre-existing/manual models first) | Working merchant catalog |
| 3. 3D Product Scanning | Capture, upload, scan jobs, frame extraction, photogrammetry, GLB, preview, approval (assisted first) | End-to-end digitization workflow |
| 4. Room Scanning | Capture, dimensions, doors/windows, geometry, preview, saving | Customer room in 3D |
| 5. AI Furniture Selection | Catalog retrieval, budget/dimension filtering, categories, placement, collision validation | Auto-furnished room with real products |
| 6. Interactive 3D Editor | Unity integration, GLB loading, editing, first-person navigation, touch, live budget | Interactive room editing |
| 7. Shopping | Single/multi-store, product list, merchant grouping, inquiries, notifications | Complete shopping workflow |
| 8. Testing & Optimization | Android, iOS, performance, 3D models, budget, API, UI, security | Demonstrable cross-platform prototype |

---

## 15. MVP Scope and Priorities

**Must have:** customer and merchant accounts; store profiles; product catalog; real 3D models; prices and dimensions; optional stock visibility; room dimensions; basic room scanning; budget-based selection; automatic placement; interactive 3D room; manual editing; single- and multi-store designs; live price calculation.

**Should have:** automatic furniture reconstruction; advanced room reconstruction; door/window detection; variant switching; multiple design suggestions; saved design history; purchase inquiries.

**Future:** online payments; delivery; AR placement in the real room; merchant analytics; recommendations; advanced layout optimization; ratings and reviews; promotions; merchant subscription plans.

---

## 16. Acceptance Criteria

The prototype succeeds when this scenario works end to end:

1. A merchant registers.
2. The merchant creates a store profile.
3. The merchant adds a real furniture product.
4. The merchant uploads its 3D model.
5. The merchant enters its price and dimensions.
6. The product becomes visible in the catalog.
7. A customer registers.
8. The customer scans a room and enters its dimensions.
9. The customer enters a budget.
10. The customer selects one or multiple stores.
11. The design engine selects real products from those stores.
12. The system creates a valid furniture layout.
13. The customer opens the interactive 3D room.
14. The customer walks around and explores the room.
15. The customer moves, removes, or replaces furniture.
16. The total price updates immediately.
17. The final design stays within the budget.
18. The customer saves the design.
19. The customer submits a purchase inquiry.
20. The relevant merchant receives the inquiry.

**The entire workflow must be demonstrated with actual product records and 3D models, not static mockups.**

---

## 17. Technical Risks

| Risk | Proposed solution |
|---|---|
| Poor 3D scan quality | Quality validation and manual review |
| Incorrect furniture dimensions | Manual measurement and scale calibration |
| Inaccurate room reconstruction | Manual dimensions and correction tools |
| High mobile rendering load | GLB optimization and LOD |
| Furniture collisions | Bounding boxes and placement validation |
| No suitable products within budget | Alternative combinations and clear feedback |
| Slow 3D processing | Asynchronous processing jobs |
| Unsupported scanning devices | Device capability checks and fallback workflow |

**Important:** A smartphone video does not guarantee an accurate 3D reconstruction or exact physical dimensions. Models and measurements must be validated before being used for precise furniture placement.

---

## 18. Final Project Definition

A cross-platform mobile application that digitizes furniture stores and turns their real products into interactive 3D catalogs. Customers scan their rooms, enter dimensions and budget, and receive automatically generated designs built exclusively from real merchant products. They explore the result in interactive 3D, customize the arrangement, combine products from different merchants, and submit purchase inquiries.

**Core value:** the connection between real furniture inventory, accurate room dimensions, budget-aware design, and interactive 3D shopping.

The prototype prioritizes demonstrating this complete experience before investing in full automation of photogrammetry, advanced AI, and production-level room reconstruction.
