# 📚 Book Haven - Modern E-Commerce Platform

A sophisticated book e-commerce platform built with Symfony 6+, featuring modern UI/UX design, comprehensive book management, and seamless shopping experience.

## ✨ Key Features

**🎨 Frontend & Design**
- Beautiful, responsive design with purple & white theme
- Modern glassmorphism effects and smooth animations
- Mobile-first approach with Tailwind CSS
- Interactive book catalog with quick view functionality

**📖 Book Management**
- Comprehensive book catalog with advanced filtering
- Category-based browsing and search functionality
- Book details with images, descriptions, and metadata
- Admin panel for book management (CRUD operations)

**🛒 Shopping Experience**
- Intuitive shopping cart with quantity management
- Secure checkout process with Stripe integration
- Real-time cart updates and inventory tracking
- Wishlist functionality and book sharing

**🔐 User Management**
- User registration and authentication
- Secure login with role-based access control
- Password reset functionality

## 🛠 Tech Stack

- **Backend:** PHP 8.2+, Symfony 6+, Doctrine ORM
- **Frontend:** Twig, Tailwind CSS, JavaScript
- **Database:** MySQL/PostgreSQL
- **Payment:** Stripe Integration

## 🚀 Quick Start

1. **Clone the repository**
```bash
git clone https://github.com/Gharsallah-Islem/Book-e-commerece-project.git
cd Book-e-commerece-project
```

2. **Install dependencies**
```bash
composer install
```

3. **Set up environment**
```bash
cp .env.example .env
```
Then edit `.env` with your actual database credentials and API keys.

4. **Set up database**
```bash
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate
```

5. **Start the development server**
```bash
symfony serve -d
```

## 📱 Features Showcase

- **Homepage:** Hero section with featured books and trending collections
- **Catalog:** Advanced filtering, sorting, and quick view modals
- **Product Details:** Enhanced book information with add-to-cart functionality
- **Shopping Cart:** Modern cart interface with easy quantity management
- **Admin Panel:** Complete book management system

## 🔧 Configuration

### Required Environment Variables

Copy `.env.example` to `.env` and configure:

- `DATABASE_URL` - Your database connection string
- `STRIPE_PUBLIC_KEY` - Your Stripe public key
- `STRIPE_SECRET_KEY` - Your Stripe secret key
- `GOOGLE_CLIENT_ID` - Google OAuth client ID
- `GOOGLE_CLIENT_SECRET` - Google OAuth client secret
- `MAILER_DSN` - Email service configuration
- `GEMINI_API_KEY` - Gemini API key for AI features

## 🎯 Perfect For

- Learning modern Symfony development
- E-commerce platform development
- Book store or library management systems

---

*Built with ❤️ using Symfony and modern web technologies*
