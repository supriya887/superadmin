-- Run on tizzy_product_service_db (pgsql_product)
CREATE TABLE IF NOT EXISTS public.blogs (
    id BIGSERIAL PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL,
    category VARCHAR(100) NULL,
    author_name VARCHAR(150) NULL DEFAULT 'Tizzy Cloud Team',
    featured_image VARCHAR(255) NULL,
    short_description TEXT NULL,
    content TEXT NOT NULL,
    meta_title VARCHAR(255) NULL,
    meta_description TEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    published_at TIMESTAMP NULL,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    CONSTRAINT blogs_slug_unique UNIQUE (slug)
);
