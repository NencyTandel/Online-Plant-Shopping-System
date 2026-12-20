<?php
include 'database.php';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>UPVAN - Plant Nursery</title>

    <link rel="stylesheet" href="style.css">

    <style>
        .home-nav {
            background: #2e7d32;
            padding: 18px 6%;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .home-logo {
            color: white;
            font-size: 28px;
            font-weight: bold;
            text-decoration: none;
        }

        .home-nav-links {
            display: flex;
            gap: 25px;
            align-items: center;
        }

        .home-nav-links a {
            color: white;
            text-decoration: none;
            font-weight: 500;
        }

        .login-btn {
            background: white;
            color: #2e7d32 !important;
            padding: 9px 18px;
            border-radius: 20px;
        }

        .hero {
            min-height: 500px;
            background: linear-gradient(
                rgba(27, 94, 32, 0.75),
                rgba(46, 125, 50, 0.65)
            ),
            url('https://images.unsplash.com/photo-1497250681960-ef046c08a56e?auto=format&fit=crop&w=1600&q=80');

            background-size: cover;
            background-position: center;

            display: flex;
            align-items: center;
            padding: 60px 8%;
        }

        .hero-content {
            max-width: 650px;
            color: white;
        }

        .hero-content h1 {
            font-size: 55px;
            margin-bottom: 15px;
        }

        .hero-content p {
            font-size: 19px;
            line-height: 1.7;
            margin-bottom: 30px;
        }

        .hero-buttons {
            display: flex;
            gap: 15px;
        }

        .hero-btn {
            display: inline-block;
            padding: 13px 25px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: bold;
        }

        .hero-btn.primary {
            background: white;
            color: #2e7d32;
        }

        .hero-btn.secondary {
            border: 2px solid white;
            color: white;
        }

        .home-section {
            padding: 60px 7%;
        }

        .section-heading {
            text-align: center;
            margin-bottom: 35px;
        }

        .section-heading h2 {
            color: #2e7d32;
            font-size: 32px;
            margin-bottom: 10px;
        }

        .section-heading p {
            color: #777;
        }

        .category-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
        }

        .category-box {
            background: white;
            padding: 30px 20px;
            text-align: center;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .category-icon {
            font-size: 42px;
            margin-bottom: 15px;
        }

        .category-box h3 {
            color: #2e7d32;
        }

        .plant-grid-home {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 25px;
        }

        .home-plant-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .home-plant-card img {
            width: 100%;
            height: 220px;
            object-fit: cover;
        }

        .home-plant-info {
            padding: 18px;
        }

        .home-plant-info h3 {
            color: #2e7d32;
            margin-bottom: 8px;
        }

        .home-plant-info p {
            color: #666;
            font-size: 14px;
        }

        .home-price {
            margin-top: 10px;
            font-size: 18px;
            font-weight: bold;
            color: #333;
        }

        .empty-message {
            text-align: center;
            background: white;
            padding: 35px;
            border-radius: 12px;
            color: #777;
        }

        .about-section {
            background: #e8f5e9;
        }

        .about-content {
            max-width: 900px;
            margin: auto;
            text-align: center;
        }

        .about-content p {
            color: #555;
            line-height: 1.8;
            font-size: 16px;
        }

        .home-footer {
            background: #1b5e20;
            color: white;
            text-align: center;
            padding: 25px;
        }

        @media (max-width: 700px) {

            .home-nav {
                flex-direction: column;
                gap: 15px;
            }

            .home-nav-links {
                flex-wrap: wrap;
                justify-content: center;
            }

            .hero-content h1 {
                font-size: 40px;
            }

            .hero-content p {
                font-size: 16px;
            }

            .hero-buttons {
                flex-direction: column;
            }
        }
    </style>

</head>

<body>

<!-- ================= NAVBAR ================= -->

<nav class="home-nav">

    <a href="index.php" class="home-logo">
        🌿 UPVAN
    </a>

    <div class="home-nav-links">

        <a href="#home">Home</a>

        <a href="#categories">Categories</a>

        <a href="#plants">Plants</a>

        <a href="#about">About</a>

        <a href="login.php" class="login-btn">
            Login
        </a>

    </div>

</nav>


<!-- ================= HERO ================= -->

<section class="hero" id="home">

    <div class="hero-content">

        <h1>Bring Nature Home</h1>

        <p>
            Discover beautiful plants for your home and garden.
            Browse our collection and bring a little more green
            into your everyday life.
        </p>

        <div class="hero-buttons">

            <a href="#plants" class="hero-btn primary">
                Explore Plants
            </a>

            <a href="login.php" class="hero-btn secondary">
                Login
            </a>

        </div>

    </div>

</section>


<!-- ================= CATEGORIES ================= -->

<section class="home-section" id="categories">

    <div class="section-heading">

        <h2>Plant Categories</h2>

        <p>
            Explore plants according to your needs.
        </p>

    </div>

    <div class="category-grid">

        <?php

        $category_sql = "
            SELECT category_id, category_name, description
            FROM plant_categories
            WHERE status = 'Active'
            ORDER BY category_id DESC
        ";

        $category_result = mysqli_query($conn, $category_sql);

        if ($category_result && mysqli_num_rows($category_result) > 0) {

            while ($category = mysqli_fetch_assoc($category_result)) {

        ?>

                <div class="category-box">

                    <div class="category-icon">
                        🌱
                    </div>

                    <h3>
                        <?php echo htmlspecialchars($category['category_name']); ?>
                    </h3>

                    <p>
                        <?php
                        echo htmlspecialchars(
                            (isset($category['description']) ? $category['description'] : '')
                        );
                        ?>
                    </p>

                </div>

        <?php

            }

        } else {

        ?>

            <div class="empty-message">
                Plant categories will appear here.
            </div>

        <?php } ?>

    </div>

</section>


<!-- ================= PLANTS ================= -->

<section class="home-section" id="plants">

    <div class="section-heading">

        <h2>Featured Plants</h2>

        <p>
            Discover plants available in our nursery.
        </p>

    </div>

    <div class="plant-grid-home">

        <?php

        $plant_sql = "
            SELECT
                p.plant_id,
                p.plant_name,
                p.description,
                p.price,
                p.image,
                c.category_name
            FROM plant p
            INNER JOIN plant_categories c
                ON p.category_id = c.category_id
            WHERE p.status = 'Available'
              AND c.status = 'Active'
            ORDER BY p.plant_id DESC
            LIMIT 8
        ";

        $plant_result = mysqli_query($conn, $plant_sql);

        if ($plant_result && mysqli_num_rows($plant_result) > 0) {

            while ($plant = mysqli_fetch_assoc($plant_result)) {

        ?>

                <div class="home-plant-card">

                    <?php if (!empty($plant['image'])) { ?>

                        <img
                            src="uploads/plants/<?php echo htmlspecialchars($plant['image']); ?>"
                            alt="<?php echo htmlspecialchars($plant['plant_name']); ?>"
                        >

                    <?php } else { ?>

                        <div style="
                            height:220px;
                            background:#e8f5e9;
                            display:flex;
                            align-items:center;
                            justify-content:center;
                            font-size:70px;
                        ">
                            🌱
                        </div>

                    <?php } ?>

                    <div class="home-plant-info">

                        <h3>
                            <?php echo htmlspecialchars($plant['plant_name']); ?>
                        </h3>

                        <p>
                            <?php
                            echo htmlspecialchars(
                                $plant['category_name']
                            );
                            ?>
                        </p>

                        <p>
                            <?php
                            echo htmlspecialchars(
                                (isset($plant['description']) ? $plant['description'] : '')
                            );
                            ?>
                        </p>

                        <div class="home-price">
                            ₹<?php echo number_format($plant['price'], 2); ?>
                        </div>

                    </div>

                </div>

        <?php

            }

        } else {

        ?>

            <div class="empty-message">
                No plants are available yet.
            </div>

        <?php } ?>

    </div>

</section>


<!-- ================= ABOUT ================= -->

<section class="home-section about-section" id="about">

    <div class="section-heading">

        <h2>About UPVAN</h2>

    </div>

    <div class="about-content">

        <p>
            UPVAN is a plant nursery management system that connects
            customers with suppliers and makes it easy to discover,
            order and review plants online. Suppliers can manage their
            plants and stock, while administrators can manage customers,
            categories, offers, orders and reviews.
        </p>

    </div>

</section>


<!-- ================= FOOTER ================= -->

<footer class="home-footer">

    <p>
        © <?php echo date("Y"); ?> UPVAN Plant Nursery.
        All Rights Reserved.
    </p>

</footer>

</body>

</html>

